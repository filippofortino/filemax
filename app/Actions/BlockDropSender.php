<?php

declare(strict_types=1);

namespace App\Actions;

use App\Jobs\PurgeTransfer;
use App\Models\Drop;
use App\Models\Organization;
use App\Models\Transfer;
use App\Services\Audit;
use App\Services\TransferStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final readonly class BlockDropSender
{
    public function __construct(private TransferStorage $storage) {}

    /**
     * Blocks the sender of an upload received through a Drop link and stops their uploads in progress. Returns the blocked email.
     * Given an organization, only uploads in progress there stop: an API token reaches no other.
     */
    public function handle(Transfer $transfer, ?Organization $organization = null): string
    {
        $drop = $transfer->drop;
        abort_if($drop === null || ! $drop->personal || $drop->closed_at !== null || $transfer->sender_email === null, 404);

        $email = mb_strtolower(mb_trim($transfer->sender_email));
        // Finalize holds a shared lock on the Drop while it checks blocks and marks an upload received, so the two can't interleave.
        DB::transaction(function () use ($drop, $email): void {
            Drop::query()->lockForUpdate()->findOrFail($drop->id, ['id']);
            $blocked = $drop->blockedSenders()->firstOrCreate(['email' => $email]);
            if ($blocked->wasRecentlyCreated) {
                Audit::event('drop.sender_blocked')->on($blocked)->in($drop->organization_id)->owner($drop->user_id)
                    ->details('On the Drop link '.$drop->title)->log();
            }
        });

        // Uploads still in progress stop now; ones the owner already received stay.
        $uploading = $drop->submissions()->where('sender_email', $email)->where('status', 'uploading')->whereNull('revoked_at')
            ->when($organization, fn (Builder $uploads, Organization $organization): Builder => $uploads->whereBelongsTo($organization))->get();
        foreach ($uploading as $upload) {
            $revoked = $this->storage->withTransferLock($upload, fn (Transfer $upload): bool => $upload->status === 'uploading' && $upload->revoked_at === null && $upload->update(['revoked_at' => now()]));
            if ($revoked) {
                dispatch(new PurgeTransfer($upload->id));
            }
        }

        return $email;
    }
}
