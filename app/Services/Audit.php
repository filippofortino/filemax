<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Drop;
use App\Models\DropBlockedSender;
use App\Models\Organization;
use App\Models\OrganizationDomain;
use App\Models\OrganizationInvitation;
use App\Models\PersonalAccessToken;
use App\Models\Secret;
use App\Models\Transfer;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Stringable;

/**
 * Records one audit log event through spatie/laravel-activitylog:
 *
 *     Audit::event('transfer.extended')->on($transfer)->changes(['Expiry' => [$before, $after]])->log();
 *
 * Who did it comes from the request (the signed-in user, or someone with a link) unless by(), byGuest(), byAnonymous()
 * or bySystem() says otherwise; outside a request it is Filemax itself. Each instance records one event, so nothing is
 * shared between requests under Octane.
 */
final class Audit
{
    /** Filters in the audit log and Settings › Activity, in the order they're shown. */
    public const array CATEGORIES = [
        'members' => 'Members',
        'transfers' => 'Transfers',
        'drops' => 'Drops',
        'droplink' => 'Drop link',
        'secrets' => 'Secrets',
        'api' => 'API and CLI',
        'settings' => 'Settings',
        'account' => 'Your account',
    ];

    /**
     * Every event Filemax records: its category, and the sentence the log shows, where {item} is the thing it was
     * about (drawn bold) and other {names} come from with(). Flagged events get a warning sign.
     *
     * @var array<string, array{0: string, 1: string, 2?: true}>
     */
    public const array EVENTS = [
        'organization.joined' => ['members', 'Joined {item}'],
        'invite.sent' => ['members', 'Invited {item} as {role}'],
        'invite.resent' => ['members', 'Sent the invite to {item} again'],
        'invite.cancelled' => ['members', 'Cancelled the invite to {item}'],
        'invite.expired' => ['members', 'The invite to {item} expired'],
        'member.role_changed' => ['members', 'Changed the role of {item}'],
        'member.removed' => ['members', 'Removed {item} from the organization'],

        'organization.renamed' => ['settings', 'Renamed the organization to {item}'],
        'organization.logo_changed' => ['settings', '{action} the logo of {item}'],
        'organization.branding_changed' => ['settings', 'Changed the branding of {item}'],
        'domain.added' => ['settings', 'Added the allowed domain {item}'],
        'domain.removed' => ['settings', 'Removed the allowed domain {item}'],
        'audit.exported' => ['settings', 'Exported the audit log of {item}'],

        'transfer.sent' => ['transfers', 'Sent {item}'],
        'transfer.emailed' => ['transfers', 'Emailed {item}'],
        'transfer.visibility_changed' => ['transfers', 'Made {item} {visibility}'],
        'transfer.extended' => ['transfers', 'Extended {item}'],
        'transfer.deleted' => ['transfers', 'Deleted the transfer {item}'],
        'transfer.expired' => ['transfers', '{item} expired'],
        'transfer.purged' => ['transfers', 'Removed the files of {item}'],
        'transfer.opened' => ['transfers', 'Opened {item}'],
        'transfer.downloaded' => ['transfers', 'Downloaded {item}'],
        'transfer.wrong_password' => ['transfers', 'Entered a wrong password on {item}', true],

        'drop.created' => ['drops', 'Created the Drop {item}'],
        'drop.closed' => ['drops', 'Closed the Drop {item}'],
        'drop.received' => ['drops', 'Uploaded {files} to {target} {item}'],
        'drop.upload_deleted' => ['drops', 'Deleted the upload {item}'],
        'drop.uploads_removed' => ['drops', 'Removed the files of the upload {item}'],
        'drop.sender_blocked' => ['drops', 'Blocked {item}'],
        'drop.sender_unblocked' => ['drops', 'Unblocked {item}'],

        'droplink.turned_on' => ['droplink', 'Turned on the Drop link {item}'],
        'droplink.updated' => ['droplink', 'Changed {settings} of the Drop link {item}'],
        'droplink.paused' => ['droplink', 'Paused the Drop link {item}'],
        'droplink.resumed' => ['droplink', 'Resumed the Drop link {item}'],
        'droplink.turned_off' => ['droplink', 'Turned off the Drop link {item}'],
        'droplink.limit_reached' => ['droplink', 'The Drop link {item} reached its daily limit', true],

        'secret.created' => ['secrets', 'Created the Secret {item}'],
        'secret.opened' => ['secrets', 'Opened the Secret {item}'],
        'secret.wrong_key' => ['secrets', 'Tried a wrong key on the Secret {item}', true],
        'secret.deleted' => ['secrets', 'Deleted the Secret {item}'],
        'secret.expired' => ['secrets', 'The Secret {item} expired'],

        'token.created' => ['api', 'Created the API token {item}'],
        'token.cli_signed_in' => ['api', 'Signed in to the CLI as {item}'],
        'token.revoked' => ['api', 'Revoked the token {item}'],
        'token.expired' => ['api', 'The token {item} expired'],

        'account.created' => ['account', 'Created your account {item}'],
        'account.email_verified' => ['account', 'Verified your email {item}'],
        'account.signed_in' => ['account', 'Signed in with {method}'],
        'account.sign_in_failed' => ['account', 'A sign-in with your email failed', true],
        'account.password_changed' => ['account', 'Changed your password'],
        'account.password_reset' => ['account', 'Reset your password'],
        'account.passkey_added' => ['account', 'Added the passkey {item}'],
        'account.passkey_removed' => ['account', 'Removed the passkey {item}'],
        'account.profile_updated' => ['account', 'Changed your profile'],
        'account.settings_changed' => ['account', 'Changed your settings'],
    ];

    private ?string $organizationId = null;

    private bool $organizationGiven = false;

    private ?Model $subject = null;

    private ?string $subjectLabel = null;

    private ?string $ownerId = null;

    /** @var array<string, mixed> */
    private array $properties = [];

    /** @var list<string> */
    private array $details = [];

    /** @var array<string, array{0: string, 1: string}> */
    private array $changes = [];

    /** @var 'user'|'guest'|'anonymous'|'system'|null */
    private ?string $actorType = null;

    private ?User $user = null;

    private ?string $actorName = null;

    private ?string $actorEmail = null;

    private ?string $via = null;

    private ?CarbonInterface $at = null;

    private function __construct(private readonly string $event)
    {
        throw_unless(isset(self::EVENTS[$event]), InvalidArgumentException::class, 'Unknown audit event '.$event);
    }

    public static function event(string $event): self
    {
        return new self($event);
    }

    /** Matches lib/format.ts bytes(): 1000-based units, at most two decimals. */
    public static function bytes(int|float|null $bytes): string
    {
        $bytes = (int) $bytes;
        $unit = $bytes > 0 ? min((int) floor(log($bytes, 1000)), 5) : 0;

        return mb_rtrim(mb_rtrim(number_format($bytes / 1000 ** $unit, 2, '.', ','), '0'), '.').' '.['B', 'KB', 'MB', 'GB', 'TB', 'PB'][$unit];
    }

    /** A date in the log's time zone: "18 Dec", or with $time "18 Dec, 12:58". */
    public static function date(?CarbonInterface $date, bool $time = false): ?string
    {
        return $date?->timezone(Config::string('filemax.timezone'))->format($time ? 'j M, H:i' : 'j M');
    }

    /** "1 file", "23 files". */
    public static function count(int $count, string $noun): string
    {
        return $count.' '.Str::plural($noun, $count);
    }

    /** "Chrome on macOS", "Safari on iPhone", from a browser's User-Agent. */
    public static function device(?string $userAgent): ?string
    {
        if ($userAgent === null || $userAgent === '') {
            return null;
        }

        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/') => 'Opera',
            str_contains($userAgent, 'Firefox/') || str_contains($userAgent, 'FxiOS/') => 'Firefox',
            str_contains($userAgent, 'Chrome/') || str_contains($userAgent, 'CriOS/') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => null,
        };
        $system = match (true) {
            str_contains($userAgent, 'iPhone') => 'iPhone',
            str_contains($userAgent, 'iPad') => 'iPad',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'CrOS') => 'ChromeOS',
            str_contains($userAgent, 'Mac OS X') || str_contains($userAgent, 'Macintosh') => 'macOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => null,
        };

        return match (true) {
            $browser !== null && $system !== null => $browser.' on '.$system,
            default => $browser ?? $system ?? Str::limit($userAgent, 60),
        };
    }

    /** Where it happened. Left out, the subject's organization; null for account events, which only their person sees. */
    public function in(Organization|string|null $organization): self
    {
        $this->organizationId = $organization instanceof Organization ? $organization->id : $organization;
        $this->organizationGiven = true;

        return $this;
    }

    /** What it was about. Its name is copied, and its owner sees the event under "On your things". */
    public function on(Model $subject, ?string $label = null): self
    {
        $this->subject = $subject;
        $this->subjectLabel = $label ?? $this->labelOf($subject);
        $this->ownerId ??= match (true) {
            $subject instanceof User => $subject->id,
            $subject instanceof PersonalAccessToken => $subject->tokenable_id,
            default => $this->attribute($subject, 'user_id'),
        };

        if (! $this->organizationGiven && $subject instanceof Organization) {
            $this->organizationId = $subject->id;
        } elseif (! $this->organizationGiven) {
            $this->organizationId = $this->attribute($subject, 'organization_id');
        }

        return $this;
    }

    /** The name shown in bold when there is no model to point at, or it should read differently. */
    public function label(?string $label): self
    {
        $this->subjectLabel = $label;

        return $this;
    }

    public function owner(User|string|null $owner): self
    {
        $this->ownerId = $owner instanceof User ? $owner->id : $owner;

        return $this;
    }

    /** The grey line under the sentence. Empty parts are left out; the rest are joined with " · ". */
    public function details(?string ...$parts): self
    {
        $this->details = array_values(array_filter($parts, fn (?string $part): bool => $part !== null && $part !== ''));

        return $this;
    }

    /** @param  array<string, mixed>  $properties  Values for the sentence's {names}, and anything worth keeping. */
    public function with(array $properties): self
    {
        $this->properties = [...$this->properties, ...$properties];

        return $this;
    }

    /**
     * What changed, shown as before → after. Settings that didn't change are left out.
     *
     * @param  array<string, array{0: mixed, 1: mixed}>  $changes  Each setting's name => [before, after].
     */
    public function changes(array $changes): self
    {
        foreach ($changes as $name => [$before, $after]) {
            $before = self::value($before);
            $after = self::value($after);
            if ($before !== $after) {
                $this->changes[$name] = [$before, $after];
            }
        }

        return $this;
    }

    /** How many settings changes() kept. */
    public function changed(): int
    {
        return count($this->changes);
    }

    public function by(?User $user): self
    {
        $this->user = $user;
        $this->actorType = $user instanceof User ? 'user' : 'anonymous';

        return $this;
    }

    /** Someone without an account, known by their address or the name they typed: an emailed recipient, or a Drop sender. */
    public function byGuest(?string $email, ?string $name = null): self
    {
        $this->actorType = 'guest';
        $this->actorEmail = $email;
        $this->actorName = $name;

        return $this;
    }

    public function byAnonymous(): self
    {
        $this->actorType = 'anonymous';

        return $this;
    }

    public function bySystem(): self
    {
        $this->actorType = 'system';

        return $this;
    }

    /** @param  'web'|'cli'|'api'|'link'|'email'|'secret'|'drop'|'system'  $via */
    public function via(string $via): self
    {
        $this->via = $via;

        return $this;
    }

    /** When it happened, if not now: an expiry noticed a little after the fact. */
    public function at(CarbonInterface $at): self
    {
        $this->at = $at;

        return $this;
    }

    public function log(): ?AuditEvent
    {
        /** @var Request $request */
        $request = resolve('request');
        $inRequest = $request->route() !== null;
        $requestUser = $request->user();

        if ($this->actorType === null) {
            $this->user = $requestUser instanceof User ? $requestUser : null;
            $this->actorType = match (true) {
                $this->user instanceof User => 'user',
                $inRequest => 'anonymous',
                default => 'system',
            };
        }

        $token = $this->actorType === 'user' && $this->user?->is($requestUser) ? $this->user->currentAccessToken() : null;
        $token = $token instanceof PersonalAccessToken ? $token : null;

        $via = $this->via ?? match (true) {
            $this->actorType === 'system' => 'system',
            $token instanceof PersonalAccessToken => $token->cli ? 'cli' : 'api',
            default => 'web',
        };
        $person = $this->actorType !== 'system' && $inRequest;
        [$category, $sentence] = self::EVENTS[$this->event];
        // Shortened and tidied once, so the sentence holds exactly the label the log shows in bold.
        $this->subjectLabel = $this->subjectLabel === null ? null : Str::limit(Str::squish($this->subjectLabel), 250);

        $logger = activity($category)
            ->event($this->event)
            ->withProperties([...$this->properties, 'details' => $this->details])
            ->withChanges($this->changes === [] ? [] : [
                'old' => array_map(fn (array $change): string => $change[0], $this->changes),
                'attributes' => array_map(fn (array $change): string => $change[1], $this->changes),
            ])
            ->tap(function (AuditEvent $event) use ($token, $via, $person, $request): void {
                $event->forceFill([
                    'organization_id' => $this->organizationId,
                    'subject_label' => $this->subjectLabel,
                    'owner_id' => $this->ownerId,
                    'actor_type' => $this->actorType,
                    'actor_name' => $this->user->name ?? $this->actorName,
                    'actor_email' => $this->user->email ?? $this->actorEmail,
                    'actor_role' => $this->roleOf($this->user),
                    'via' => $via,
                    'token_id' => $token?->id,
                    'token_name' => $token?->name,
                    'ip_address' => $person ? $request->ip() : null,
                    'device' => $person && ! $token instanceof PersonalAccessToken ? self::device($request->userAgent()) : null,
                ]);
                if ($this->at instanceof CarbonInterface) {
                    // The id carries the time too, so an event recorded late still sorts where it happened.
                    $event->forceFill(['id' => (string) Str::uuid7($this->at), 'created_at' => $this->at, 'updated_at' => $this->at]);
                }
            });

        $logger = $this->user instanceof User ? $logger->causedBy($this->user) : $logger->causedByAnonymous();
        if ($this->subject instanceof Model) {
            $logger->performedOn($this->subject);
        }

        /** @var AuditEvent|null */
        return $logger->log($this->sentence($sentence));
    }

    private static function value(mixed $value): string
    {
        return match (true) {
            $value === null, $value === '' => '—',
            $value === true => 'On',
            $value === false => 'Off',
            $value instanceof CarbonInterface => (string) self::date($value, time: true),
            is_array($value) => $value === [] ? '—' : implode(', ', array_map(self::value(...), $value)),
            is_scalar($value) || $value instanceof Stringable => (string) $value,
            default => '—',
        };
    }

    private function labelOf(Model $subject): ?string
    {
        return match (true) {
            $subject instanceof Transfer => $subject->displayTitle(),
            $subject instanceof Drop => $subject->personal && $subject->handle !== null
                ? Str::after((string) $subject->linkUrl(), '://')
                : $subject->title,
            $subject instanceof Secret => $subject->displayLabel(),
            $subject instanceof User => $subject->name,
            $subject instanceof Organization => $subject->name,
            $subject instanceof OrganizationInvitation => $subject->email,
            $subject instanceof OrganizationDomain => $subject->domain,
            $subject instanceof PersonalAccessToken => $subject->name,
            $subject instanceof DropBlockedSender => $subject->email,
            default => null,
        };
    }

    /** A string attribute the model was loaded with, without tripping strict mode when it has none. */
    private function attribute(Model $model, string $key): ?string
    {
        $value = $model->getAttributes()[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    private function sentence(string $template): string
    {
        $sentence = (string) preg_replace_callback('/\{(\w+)\}/', function (array $match): string {
            if ($match[1] === 'item') {
                return $this->subjectLabel ?? '';
            }

            $value = $this->properties[$match[1]] ?? '';

            return is_scalar($value) ? (string) $value : '';
        }, $template);

        return mb_trim((string) preg_replace('/\s{2,}/', ' ', $sentence));
    }

    private function roleOf(?User $user): ?string
    {
        if (! $user instanceof User || $this->organizationId === null) {
            return null;
        }

        $role = DB::table('organization_user')->where('organization_id', $this->organizationId)->where('user_id', $user->id)->value('role');

        return is_string($role) ? $role : null;
    }
}
