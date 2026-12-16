<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Transfer;
use App\Services\Audit;
use App\Services\Expirations;
use App\Services\TransferStorage;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ExtendTransfer
{
    public function __construct(private TransferStorage $storage, private Expirations $expirations) {}

    /** Adds 7 days, as long as nobody changed the expiry since the caller read it. */
    public function handle(Transfer $transfer, string $expectedExpiry): Transfer
    {
        try {
            return $this->storage->withTransferLock($transfer, function (Transfer $transfer) use ($expectedExpiry): Transfer {
                Gate::authorize('update', $transfer);
                if ($transfer->expires_at?->equalTo($expectedExpiry) !== true) {
                    throw ValidationException::withMessages(['expected_expires_at' => __('This transfer has changed. Refresh the page and try again.')]);
                }

                if (! $transfer->canExtend()) {
                    throw ValidationException::withMessages(['expected_expires_at' => __('This transfer cannot be extended. Extensions are available in the final 7 days and for 30 days after expiry, while the files are retained.')]);
                }

                $this->expirations->catchUp($transfer);
                $before = $transfer->expires_at;
                $transfer->update(['expires_at' => now()->max($transfer->expires_at)->addDays(7)]);
                Audit::event('transfer.extended')->on($transfer)->changes(['Expires' => [$before, $transfer->expires_at]])->log();

                return $transfer;
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['expected_expires_at' => __('This transfer is busy. Please try extending it again shortly.')]);
        }
    }
}
