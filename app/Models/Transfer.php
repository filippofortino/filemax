<?php

declare(strict_types=1);

namespace App\Models;

use App\Jobs\PurgeTransfer;
use App\Models\Concerns\BelongsToOrganization;
use App\Notifications\TransferDownloaded;
use App\Services\Audit;
use Carbon\CarbonInterface;
use Database\Factories\TransferFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property string $id
 * @property string $user_id
 * @property string $token
 * @property ?string $title
 * @property ?string $message
 * @property string $visibility
 * @property ?string $password_hash
 * @property string $status
 * @property int $expires_in_days
 * @property ?CarbonInterface $expires_at
 * @property ?CarbonInterface $first_opened_at
 * @property int $download_count
 * @property ?CarbonInterface $last_downloaded_at
 * @property ?CarbonInterface $first_downloaded_at
 * @property int $preview_count
 * @property ?CarbonInterface $last_previewed_at
 * @property ?CarbonInterface $expiry_reminder_sent_at
 * @property ?CarbonInterface $revoked_at
 * @property ?CarbonInterface $purged_at
 * @property ?string $archive_status
 * @property ?string $archive_path
 * @property int $archive_progress
 * @property ?int $archive_size
 * @property ?CarbonInterface $archive_requested_at
 * @property ?string $drop_id
 * @property ?string $sender_name
 * @property ?CarbonInterface $received_at
 * @property CarbonInterface $created_at
 * @property CarbonInterface $updated_at
 * @property-read int|string|null $files_sum_size
 * @property-read User $user
 * @property-read Collection<int, TransferFile> $files
 * @property-read Collection<int, TransferArchive> $archives
 * @property-read Collection<int, TransferRecipient> $recipients
 * @property-read Collection<int, TransferActivity> $activities
 * @property-read ?Drop $drop
 */
#[Guarded(['id'])]
#[Hidden(['token', 'archive_path', 'password_hash'])]
final class Transfer extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<TransferFactory> */
    use HasFactory;

    use HasUuids;

    protected $attributes = ['status' => 'uploading', 'visibility' => 'public', 'expires_in_days' => 7, 'download_count' => 0];

    public static function booted(): void
    {
        self::creating(function (self $transfer): void {
            $transfer->token ??= Str::random(64);
        });
    }

    /**
     * Submissions that arrived through one of the owner's Drops in the organization they are working in.
     *
     * @return Builder<self>
     */
    public static function receivedBy(User $owner): Builder
    {
        return self::query()->whereBelongsTo($owner)->whereBelongsTo($owner->currentOrganization())->whereNotNull('drop_id')->where('status', 'ready');
    }

    /** Received submissions the owner hasn't opened yet and can still download. */
    public static function unopenedCountFor(User $owner): int
    {
        return self::receivedBy($owner)->whereNull('first_opened_at')->whereNull('revoked_at')->whereNull('purged_at')->where('expires_at', '>', now())->count();
    }

    /**
     * The owner's sent transfers in their current organization, once their link exists.
     *
     * @return Builder<self>
     */
    public static function history(User $owner): Builder
    {
        return self::query()->where('user_id', $owner->id)->whereBelongsTo($owner->currentOrganization())->whereNull('drop_id')->where('status', 'ready');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function applyHistoryFilters(Builder $query, string $filter, string $search): Builder
    {
        if ($filter !== 'all') {
            $query->where('visibility', $filter);
        }

        if ($search !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->whereRaw(<<<'SQL'
                LOWER(COALESCE(
                    title,
                    (
                        SELECT COALESCE(folder, original_name)
                        FROM transfer_files
                        WHERE transfer_files.transfer_id = transfers.id
                        ORDER BY position
                        LIMIT 1
                    ),
                    ?
                )) LIKE LOWER(?) ESCAPE '!'
                SQL, [__('Untitled transfer'), $pattern]);
        }

        return $query;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function applyHistoryStatus(Builder $query, string $status, CarbonInterface $now): Builder
    {
        if ($status === 'expired') {
            return $query->where(fn (Builder $query) => $query
                ->whereNotNull('revoked_at')
                ->orWhereNotNull('purged_at')
                ->orWhereNull('expires_at')
                ->orWhere('expires_at', '<=', $now));
        }

        if ($status === 'active' || $status === 'soon') {
            $query->whereNull('revoked_at')->whereNull('purged_at')->where('expires_at', '>', $now);
            if ($status === 'soon') {
                $query->where('expires_at', '<=', $now->copy()->addHours(24));
            }
        }

        return $query;
    }

    /**
     * Received submissions whose sender or title matches.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public static function applyReceivedSearch(Builder $query, string $search): Builder
    {
        if ($search === '') {
            return $query;
        }

        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';

        return $query->where(fn (Builder $matches) => $matches
            ->whereRaw("LOWER(sender_name) LIKE LOWER(?) ESCAPE '!'", [$pattern])
            ->orWhereRaw("LOWER(title) LIKE LOWER(?) ESCAPE '!'", [$pattern]));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Drop, $this> */
    public function drop(): BelongsTo
    {
        return $this->belongsTo(Drop::class);
    }

    /** @return HasMany<TransferArchive, $this> */
    public function archives(): HasMany
    {
        return $this->hasMany(TransferArchive::class);
    }

    /** Whether any file sits in this folder or below it. */
    public function hasFolder(string $folder): bool
    {
        return $this->files->contains->isIn($folder);
    }

    /** @return HasMany<TransferRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(TransferRecipient::class);
    }

    /** @return HasMany<TransferActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(TransferActivity::class);
    }

    /**
     * Credits an open, preview or download to the person behind it: a member of the transfer's organization, or the
     * recipient whose emailed link brought them here. The owner and anyone unidentified only count in the totals.
     *
     * @param  'opened'|'previewed'|'downloaded'  $kind
     */
    public function recordActivity(Request $request, string $kind, ?TransferFile $file = null, ?string $folder = null): void
    {
        $user = $request->user();
        if ($user?->id === $this->user_id) {
            return;
        }

        $memberId = $user !== null && $this->organization->hasMember($user) ? $user->id : null;
        $recipientId = $request->hasSession() ? $request->session()->get('transfer_recipients.'.$this->id) : null;
        if ($memberId === null && ! is_string($recipientId)) {
            return;
        }

        $person = ['user_id' => $memberId, 'transfer_recipient_id' => is_string($recipientId) ? $recipientId : null];
        if ($kind !== 'opened') {
            $this->activities()->create([...$person, 'kind' => $kind, 'transfer_file_id' => $file?->id, 'folder' => $folder]);

            return;
        }

        // A recipient who signs in as the member with their own address is one person, so one open covers both.
        $samePerson = $user !== null && $memberId !== null && $person['transfer_recipient_id'] !== null
            && $this->recipients()->whereKey($person['transfer_recipient_id'])->where('email', $user->email)->exists();
        DB::transaction(function () use ($person, $samePerson, $request): void {
            // The row lock keeps two page loads at once from both recording the first open.
            self::query()->lockForUpdate()->findOrFail($this->id);
            $opened = $this->activities()->where('kind', 'opened')->where(fn (Builder $query): Builder => $samePerson
                ? $query->where('user_id', $person['user_id'])->orWhere('transfer_recipient_id', $person['transfer_recipient_id'])
                : $query->where($person))->exists();

            if (! $opened) {
                $this->activities()->create([...$person, 'kind' => 'opened']);
                $this->audit($request, 'transfer.opened');
            }
        });
    }

    /**
     * Records a visit in the audit log as the signed-in person, the emailed recipient whose link this session came from,
     * or someone with the link. The owner's own visits aren't recorded.
     */
    public function audit(Request $request, string $event, ?string ...$details): void
    {
        $user = $request->user();
        if ($user?->id === $this->user_id) {
            return;
        }

        $recipientId = $request->hasSession() ? $request->session()->get('transfer_recipients.'.$this->id) : null;
        $recipient = is_string($recipientId) ? $this->recipients()->find($recipientId) : null;
        // A member who came through someone else's emailed link says whose, so it reads apart from their direct visits.
        if ($user instanceof User && $recipient instanceof TransferRecipient && $recipient->email !== $user->email) {
            $details[] = 'Through the link emailed to '.$recipient->email;
        }

        $audit = Audit::event($event)->on($this)->details(...$details);
        match (true) {
            $user instanceof User => $audit,
            $recipient instanceof TransferRecipient => $audit->byGuest($recipient->email)->via('email'),
            default => $audit->byAnonymous()->via('link'),
        };
        $audit->log();
    }

    /** @return HasMany<TransferFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(TransferFile::class)->orderBy('position')->chaperone();
    }

    /** Stops the link working and deletes the files in the background. Revoking twice is harmless. */
    public function revoke(): void
    {
        DB::transaction(function (): void {
            $transfer = self::query()->lockForUpdate()->findOrFail($this->id);
            if ($transfer->revoked_at === null) {
                $transfer->update(['revoked_at' => now()]);
                // A draft cancelled while uploading was never sent, so it isn't worth a line.
                if ($transfer->status === 'ready') {
                    Audit::event($transfer->drop_id === null ? 'transfer.deleted' : 'drop.upload_deleted')->on($transfer)->log();
                }
            }
        });
        dispatch(new PurgeTransfer($this->id));
    }

    public function isAvailable(): bool
    {
        return $this->status === 'ready' && $this->revoked_at === null && $this->purged_at === null && $this->expires_at?->isFuture() === true;
    }

    public function canExtend(): bool
    {
        $now = now();

        return $this->status === 'ready'
            && $this->revoked_at === null
            && $this->purged_at === null
            && $this->expires_at?->gt($now->copy()->subDays(30)) === true
            && $this->expires_at->lte($now->copy()->addDays(7));
    }

    /** Counts a download and emails the owner the first time someone else downloads the transfer. */
    public function recordDownload(?User $downloader): void
    {
        $now = now();
        $isFirst = $this->first_downloaded_at === null && $downloader?->id !== $this->user_id;
        $this->increment('download_count', 1, ['last_downloaded_at' => $now, 'first_downloaded_at' => $isFirst ? $now : $this->first_downloaded_at]);

        if ($isFirst && $this->user->settings->notify_transfer_downloaded) {
            $this->user->notify(new TransferDownloaded($this));
        }
    }

    public function displayTitle(): string
    {
        $first = $this->files->first();

        return $this->title ?? ($first?->folder !== null ? Str::before($first->folder, '/') : ($first->original_name ?? __('Untitled transfer')));
    }

    /** @return array<string, string> */
    public function casts(): array
    {
        return [
            'expires_in_days' => 'integer',
            'expires_at' => 'datetime',
            'first_opened_at' => 'datetime',
            'download_count' => 'integer',
            'last_downloaded_at' => 'datetime',
            'first_downloaded_at' => 'datetime',
            'preview_count' => 'integer',
            'last_previewed_at' => 'datetime',
            'expiry_reminder_sent_at' => 'datetime',
            'revoked_at' => 'datetime',
            'purged_at' => 'datetime',
            'archive_requested_at' => 'datetime',
            'archive_progress' => 'integer',
            'archive_size' => 'integer',
            'received_at' => 'datetime',
        ];
    }
}
