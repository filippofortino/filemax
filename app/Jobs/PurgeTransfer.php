<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Transfer;
use App\Models\TransferArchive;
use App\Services\Audit;
use App\Services\TransferStorage;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

#[MaxExceptions(3)]
#[Timeout(3600)]
#[Tries(0)]
#[UniqueFor(11100)]
final class PurgeTransfer implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private DateTimeInterface $retryDeadline;

    public function __construct(public string $transferId)
    {
        $this->retryDeadline = now()->addHours(2);
    }

    public function uniqueId(): string
    {
        return $this->transferId;
    }

    public function retryUntil(): DateTimeInterface
    {
        return $this->retryDeadline ??= now()->addHours(2);
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(TransferStorage $storage): void
    {
        $lock = Cache::lock('transfer-bytes:'.$this->transferId, 3700);

        if (! $lock->get()) {
            $this->release(60);

            return;
        }

        try {
            $transfer = Transfer::query()->find($this->transferId);

            if (! $transfer || $transfer->purged_at) {
                return;
            }

            // Received files go when their keep period ends; sent transfers stay 30 more days so they can be extended.
            $expired = $transfer->status === 'ready' && $transfer->expires_at?->lte($transfer->drop_id === null ? now()->subDays(30) : now());
            $abandoned = $transfer->status === 'uploading' && $transfer->updated_at->lte(now()->subDay());

            if (! $transfer->revoked_at && ! $expired && ! $abandoned) {
                return;
            }

            foreach ($transfer->files()->cursor() as $file) {
                $storage->abort($file);

                throw_unless($storage->disk()->delete($file->path), RuntimeException::class, 'Could not delete a transfer file.');
            }

            throw_unless($storage->disk()->deleteDirectory('previews/'.$transfer->id), RuntimeException::class, 'Could not delete the file previews.');

            $archivePath = $transfer->archive_path ?: 'archives/'.$transfer->id.'.zip';
            $storage->abortArchiveUploads($archivePath);

            throw_unless($storage->disk()->delete($archivePath), RuntimeException::class, 'Could not delete the transfer archive.');

            foreach ($transfer->archives as $archive) {
                $storage->abortArchiveUploads(TransferArchive::storagePath($transfer->id, $archive->folder));
            }

            throw_unless($storage->disk()->deleteDirectory('archives/'.$transfer->id), RuntimeException::class, 'Could not delete the folder archives.');

            throw_unless(Storage::disk('local')->deleteDirectory('uploads/'.$transfer->id), RuntimeException::class, 'Could not delete temporary upload parts.');

            // Rows first: once purged_at is set, a retry returns early and would leave them behind, or the event unwritten.
            DB::transaction(function () use ($transfer, $expired): void {
                $transfer->archives()->delete();
                $transfer->forceFill(['purged_at' => now(), 'archive_path' => null, 'archive_status' => null, 'archive_progress' => 0])->save();
                if ($expired && $transfer->revoked_at === null) {
                    Audit::event($transfer->drop_id === null ? 'transfer.purged' : 'drop.uploads_removed')->on($transfer)
                        ->details($transfer->drop_id === null ? 'Kept 30 days after it expired' : 'Its keep period ended')->log();
                }
            });
        } finally {
            $lock->release();
        }
    }

    public function failed(?Throwable $exception): void
    {
        report($exception ?? new RuntimeException('Transfer cleanup failed.'));
    }
}
