<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Drop;
use App\Models\PersonalAccessToken;
use App\Models\Secret;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Audit;
use App\Services\Network;
use Illuminate\Auth\Access\Response;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passkeys\Events\PasskeyDeleted;
use Laravel\Passkeys\Events\PasskeyRegistered;
use Laravel\Sanctum\Sanctum;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Password::defaults(fn (): ?Password => $this->app->isProduction()
            ? Password::min(12)->mixedCase()->numbers()->symbols()
            : null);

        Event::listen(Verified::class, function (Verified $event): void {
            if ($event->user instanceof User) {
                Audit::event('account.email_verified')->on($event->user, $event->user->email)->in(null)->by($event->user)->log();
                $event->user->joinOrganizationsByDomain();
            }
        });

        $this->recordAccountEvents();

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        // A token stops working once its owner leaves its organization.
        Sanctum::authenticateAccessTokensUsing(fn (PersonalAccessToken $token, bool $isValid): bool => $isValid
            && $token->tokenable instanceof User
            && $token->organization->hasMember($token->tokenable));

        // A token reaches only its own organization's records; anything else looks missing.
        Gate::before(function (User $user, string $ability, array $arguments): ?Response {
            $token = $user->currentAccessToken();
            $model = $arguments[0] ?? null;

            return $token instanceof PersonalAccessToken
                && ($model instanceof Transfer || $model instanceof Drop || $model instanceof Secret)
                && $model->organization_id !== $token->organization_id
                ? Response::denyAsNotFound()
                : null;
        });

        // Docs are public: anyone may read how the API works.
        Gate::define('viewApiDocs', fn (?User $user): bool => true);

        RateLimiter::for('api', function (Request $request): Limit {
            $user = $request->user('sanctum');

            return Limit::perMinute(600)->by($user instanceof User ? $user->id : $request->ip());
        });

        RateLimiter::for('drop-submissions', fn (Request $request): Limit => Limit::perHour(30)
            ->by(Network::of((string) $request->ip()))
            ->response(fn (): JsonResponse => response()->json(['message' => __('Too many uploads from your network. Try again later.')], 429)));

        $tooManyCodes = fn (): JsonResponse => response()->json(['message' => __('Too many codes requested. Try again later.')], 429);
        RateLimiter::for('drop-sender-codes', function (Request $request) use ($tooManyCodes): array {
            $network = Network::of((string) $request->ip());
            // A malformed request without an email is keyed by network, so it can't use up a shared bucket.
            $email = mb_strtolower($request->string('email')->trim()->toString()) ?: $network;

            return [
                Limit::perMinute(1)->by('drop-code-minute:'.$email)->response($tooManyCodes),
                Limit::perHour(5)->by('drop-code-hour:'.$email)->response($tooManyCodes),
                Limit::perHour(10)->by('drop-code-network:'.$network)->response($tooManyCodes),
            ];
        });
    }

    public function register(): void
    {
        $disk = 'filesystems.disks.'.Config::string('filemax.disk', 'local');

        if (Config::get($disk.'.driver') === 's3') {
            // The SDK's automatic checksum pass rewinds nonseekable HTTP streams.
            Config::set($disk.'.response_checksum_validation', 'when_required');
        }
    }

    /** Account events go in Settings › Activity only: organization admins don't see their members' sign-ins. */
    private function recordAccountEvents(): void
    {
        Event::listen(Registered::class, function (Registered $event): void {
            if ($event->user instanceof User) {
                Audit::event('account.created')->on($event->user, $event->user->email)->in(null)->by($event->user)->log();
            }
        });

        Event::listen(Login::class, function (Login $event): void {
            $method = match (request()->route()?->getName()) {
                'login.store' => 'your password',
                'passkey.login' => 'a passkey',
                default => null, // Signing in right after creating the account, or from a remembered session.
            };
            if ($method !== null && $event->user instanceof User) {
                Audit::event('account.signed_in')->on($event->user)->in(null)->by($event->user)->with(['method' => $method])->log();
            }
        });

        Event::listen(Failed::class, function (Failed $event): void {
            if ($event->user instanceof User) {
                Audit::event('account.sign_in_failed')->on($event->user)->in(null)->byAnonymous()->details('Wrong password')->log();
            }
        });

        Event::listen(PasskeyRegistered::class, function (PasskeyRegistered $event): void {
            if ($event->user instanceof User) {
                Audit::event('account.passkey_added')->on($event->user, $event->passkey->name)->in(null)->by($event->user)->log();
            }
        });

        Event::listen(PasskeyDeleted::class, function (PasskeyDeleted $event): void {
            if ($event->user instanceof User) {
                Audit::event('account.passkey_removed')->on($event->user, $event->passkey->name)->in(null)->by($event->user)->log();
            }
        });
    }
}
