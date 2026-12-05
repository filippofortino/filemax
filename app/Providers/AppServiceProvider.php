<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Drop;
use App\Models\PersonalAccessToken;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Auth\Access\Response;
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
use Laravel\Sanctum\Sanctum;

final class AppServiceProvider extends ServiceProvider
{
    /** One IPv6 /64 is one network, so it shares a single rate-limit bucket; IPv4-mapped addresses stay per IPv4 address. */
    public static function network(string $ip): string
    {
        $binary = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false ? false : inet_pton($ip);

        if ($binary === false) {
            return $ip;
        }

        if (mb_substr($binary, 0, 12, '8bit') === str_repeat("\0", 10)."\xff\xff") {
            return (string) inet_ntop(mb_substr($binary, 12, 4, '8bit'));
        }

        return (string) inet_ntop(mb_substr($binary, 0, 8, '8bit').str_repeat("\0", 8));
    }

    public function boot(): void
    {
        Password::defaults(fn (): ?Password => $this->app->isProduction()
            ? Password::min(12)->mixedCase()->numbers()->symbols()
            : null);

        Event::listen(Verified::class, function (Verified $event): void {
            if ($event->user instanceof User) {
                $event->user->joinOrganizationsByDomain();
            }
        });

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
                && ($model instanceof Transfer || $model instanceof Drop)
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
            ->by(self::network((string) $request->ip()))
            ->response(fn (): JsonResponse => response()->json(['message' => 'Too many uploads from your network. Try again later.'], 429)));

        $tooManyCodes = fn (): JsonResponse => response()->json(['message' => 'Too many codes requested. Try again later.'], 429);
        RateLimiter::for('drop-sender-codes', function (Request $request) use ($tooManyCodes): array {
            $network = self::network((string) $request->ip());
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
}
