<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Transfer;
use App\Models\TransferFile;
use App\Services\Audit;
use App\Services\TransferStorage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class PublishTransfer
{
    public function __construct(private TransferStorage $storage) {}

    /** Creates the link once every file has uploaded. Publishing again returns the same link. */
    public function handle(Transfer $transfer): Transfer
    {
        Gate::authorize('view', $transfer);

        return $this->storage->withTransferLock($transfer, function (Transfer $transfer): Transfer {
            abort_if($transfer->revoked_at !== null || $transfer->purged_at !== null, 410, __('This transfer was cancelled.'));
            if ($transfer->status !== 'ready') {
                $transfer->load('files');
                if ($transfer->files->isEmpty() || $transfer->files->contains(fn (TransferFile $file): bool => $file->status !== 'ready')) {
                    throw ValidationException::withMessages(['files' => __('Complete at least one file and retry any failed files before creating your link.')]);
                }

                if (Gate::denies('update', $transfer)) {
                    throw ValidationException::withMessages(['visibility' => __('You’re no longer a member of :organization, so this link can’t be created.', ['organization' => $transfer->organization->name])]);
                }

                foreach ($transfer->files as $file) {
                    $this->storage->verify($file);
                }

                $transfer->update(['status' => 'ready', 'expires_at' => now()->addDays($transfer->expires_in_days)]);
                Audit::event('transfer.sent')->on($transfer)->details(
                    Audit::count($transfer->files->count(), 'file').', '.Audit::bytes($transfer->files->sum(fn (TransferFile $file): int => $file->size)),
                    match (true) {
                        $transfer->visibility === 'members' => 'Members only',
                        $transfer->password_hash !== null => 'Anyone with the link and password',
                        default => 'Anyone with the link',
                    },
                    'Expires '.Audit::date($transfer->expires_at),
                )->log();
            }

            return $transfer->load(['files', 'organization']);
        });
    }
}
