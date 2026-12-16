<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Services\Audit;
use Carbon\CarbonInterface;
use Database\Factories\DropFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A link that lets people without an account upload files to its owner. Each submission is a Transfer.
 *
 * @property string $id
 * @property string $user_id
 * @property string $token
 * @property string $title
 * @property ?string $instructions
 * @property bool $personal
 * @property ?string $handle
 * @property ?CarbonInterface $paused_at
 * @property bool $require_email_code
 * @property ?int $daily_limit
 * @property ?int $sender_daily_limit
 * @property bool $notify_each_upload
 * @property ?CarbonInterface $closes_at
 * @property ?CarbonInterface $closed_at
 * @property int $keep_days
 * @property ?int $max_file_size
 * @property ?int $max_submission_size
 * @property ?list<string> $file_types
 * @property ?list<string> $extensions
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 * @property-read User $user
 * @property-read Collection<int, Transfer> $submissions
 * @property-read Collection<int, DropBlockedSender> $blockedSenders
 * @property-read ?int $submissions_count
 */
#[Guarded(['id'])]
#[Hidden(['token'])]
final class Drop extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<DropFactory> */
    use HasFactory;

    use HasUuids;

    /** Extensions each preset accepts, lower case and without the dot. */
    public const array FILE_TYPES = [
        'documents' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv'],
        'images' => ['jpg', 'jpeg', 'png', 'heic', 'gif', 'webp', 'svg', 'psd', 'ai'],
        'videos' => ['mp4', 'mov', 'avi', 'webm', 'mkv'],
    ];

    /** Largest file a Drop accepts; an owner can lower it, never raise it. */
    public const int MAX_FILE_SIZE = 100_000_000_000;

    /** Handles a Drop link can never use. */
    public const array RESERVED_HANDLES = [
        'admin', 'api', 'app', 'filemax', 'help', 'support', 'www', 'drop', 'drops', 'mail', 'login', 'logout', 'register', 'signup',
        'settings', 'account', 'billing', 'about', 'terms', 'privacy', 'security', 'status', 'docs', 'blog', 'team', 'teams', 'received',
        'transfers', 'secrets', 'storage', 'build', 'assets', 'static', 'drop-uploads', 'up', 'null', 'undefined',
        'forgot-password', 'reset-password', 'welcome', 'switch-account', 'organization', 'locale',
    ];

    public const string HANDLE_PATTERN = '/^[a-z][a-z0-9-]{1,28}[a-z0-9]$/';

    public static function booted(): void
    {
        self::creating(function (self $drop): void {
            $drop->token ??= Str::random(16);
        });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function applyStatus(Builder $query, string $status, CarbonInterface $now): Builder
    {
        return match ($status) {
            'open' => $query->whereNull('closed_at')->where('closes_at', '>', $now),
            'closed' => $query->where(fn (Builder $closed) => $closed->whereNotNull('closed_at')->orWhere('closes_at', '<=', $now)),
            default => $query,
        };
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Transfer, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(Transfer::class);
    }

    /**
     * Stops accepting uploads now, and says whether it did. A Drop past its deadline stays "reached its deadline" rather
     * than "closed by you".
     */
    public function close(?string $reason = null): bool
    {
        return DB::transaction(function () use ($reason): bool {
            $closed = self::query()->whereKey($this->id)->whereNull('closed_at')->where('closes_at', '>', now())->update(['closed_at' => now()]);
            if ($closed > 0) {
                Audit::event('drop.closed')->on($this)
                    ->details($reason, Audit::count($this->submissions()->where('status', 'ready')->count(), 'upload').' received')
                    ->log();
            }

            return $closed > 0;
        });
    }

    /** @return HasMany<DropBlockedSender, $this> */
    public function blockedSenders(): HasMany
    {
        return $this->hasMany(DropBlockedSender::class);
    }

    public function isPaused(): bool
    {
        return $this->paused_at !== null;
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null && $this->paused_at === null && ($this->closes_at === null || $this->closes_at->isFuture());
    }

    public function linkUrl(): ?string
    {
        return $this->handle === null ? null : route('drop-link.show', $this->handle);
    }

    public function closedAt(): ?CarbonInterface
    {
        return $this->closed_at ?? $this->closes_at;
    }

    /** Uploads already started when the Drop closed may still finish within a day; null means no deadline yet. */
    public function acceptsUploadsUntil(): ?CarbonInterface
    {
        return $this->closedAt()?->addDay();
    }

    public function startOfToday(): CarbonInterface
    {
        return today(Config::string('filemax.timezone'))->utc();
    }

    /** Submissions this Drop received since midnight that count against its daily cap. */
    public function submissionsToday(): int
    {
        return $this->submissions()->where('created_at', '>=', $this->startOfToday())->whereNull('revoked_at')->count();
    }

    /** Submissions from one verified email since midnight that count against the sender cap. */
    public function submissionsTodayFrom(string $email): int
    {
        return $this->submissions()->where('sender_email', $email)->where('created_at', '>=', $this->startOfToday())->whereNull('revoked_at')->count();
    }

    /** Cache key of the pending sender code for one email on this link. */
    public function senderCodeKey(string $email): string
    {
        return 'drop-code:'.$this->id.':'.hash('sha256', $email);
    }

    /**
     * The Drop as the public page sees it. Like transfers and secrets, the owner's name and photo follow their privacy setting.
     *
     * @return array{token: string, title: string, instructions: ?string, owner: array{name: string, avatar_url: ?string}|null, organization: ?string, open: bool, closes_at: ?string, closed_at: ?string, closed_early: bool, max_file_size: int, max_submission_size: ?int, file_types: list<string>, extensions: list<string>, accepted_extensions: list<string>}
     */
    public function publicPageProps(bool $showOwner): array
    {
        $owner = $showOwner ? $this->user : null;

        return [
            'token' => $this->token,
            'title' => $this->title,
            'instructions' => $this->instructions,
            'owner' => $owner ? ['name' => $owner->name, 'avatar_url' => $owner->avatarUrl()] : null,
            'organization' => $this->organization->publicName(),
            'open' => $this->isOpen(),
            'closes_at' => $this->closes_at?->toIso8601String(),
            'closed_at' => $this->closedAt()?->toIso8601String(),
            'closed_early' => $this->closed_at !== null,
            'max_file_size' => $this->maxFileSize(),
            'max_submission_size' => $this->max_submission_size,
            'file_types' => $this->file_types ?? [],
            'extensions' => $this->extensions ?? [],
            'accepted_extensions' => $this->acceptedExtensions(),
        ];
    }

    /** @return list<string> Empty when any file type is accepted. */
    public function acceptedExtensions(): array
    {
        $extensions = [];
        foreach ($this->file_types ?? [] as $type) {
            $extensions = [...$extensions, ...self::FILE_TYPES[$type] ?? []];
        }

        return array_values(array_unique([...$extensions, ...$this->extensions ?? []]));
    }

    public function accepts(string $name): bool
    {
        $accepted = $this->acceptedExtensions();

        return $accepted === [] || in_array(Str::lower(pathinfo($name, PATHINFO_EXTENSION)), $accepted, true);
    }

    public function maxFileSize(): int
    {
        return $this->max_file_size ?? self::MAX_FILE_SIZE;
    }

    /** @return array<string, string> */
    public function casts(): array
    {
        return [
            'closes_at' => 'datetime',
            'closed_at' => 'datetime',
            'paused_at' => 'datetime',
            'personal' => 'boolean',
            'require_email_code' => 'boolean',
            'notify_each_upload' => 'boolean',
            'keep_days' => 'integer',
            'max_file_size' => 'integer',
            'max_submission_size' => 'integer',
            'file_types' => 'array',
            'extensions' => 'array',
        ];
    }
}
