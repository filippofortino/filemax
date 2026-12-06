<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\PurgeTransfer;
use App\Models\Drop;
use App\Models\DropBlockedSender;
use App\Models\Transfer;
use App\Models\User;
use App\Services\TransferStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class DropBlockedSenderController
{
    public function store(Transfer $transfer, TransferStorage $storage): RedirectResponse
    {
        Gate::authorize('viewReceived', $transfer);

        $drop = $transfer->drop;
        abort_if($drop === null || ! $drop->personal || $drop->closed_at !== null || $transfer->sender_email === null, 404);

        $email = mb_strtolower(mb_trim($transfer->sender_email));
        // Finalize holds a shared lock on the Drop while it checks blocks and marks an upload received, so the two can't interleave.
        DB::transaction(function () use ($drop, $email): void {
            Drop::query()->lockForUpdate()->findOrFail($drop->id, ['id']);
            $drop->blockedSenders()->firstOrCreate(['email' => $email]);
        });

        // Uploads still in progress stop now; ones the owner already received stay.
        $uploading = $drop->submissions()->where('sender_email', $email)->where('status', 'uploading')->whereNull('revoked_at')->get();
        foreach ($uploading as $upload) {
            $revoked = $storage->withTransferLock($upload, fn (Transfer $upload): bool => $upload->status === 'uploading' && $upload->revoked_at === null && $upload->update(['revoked_at' => now()]));
            if ($revoked) {
                dispatch(new PurgeTransfer($upload->id));
            }
        }

        Inertia::flash('toast', ['title' => 'Sender blocked', 'description' => "Nothing {$email} sends through your Drop link will reach you."]);

        return back();
    }

    public function destroy(Request $request, DropBlockedSender $blockedSender): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $blockedSender->drop->user_id === $user->id, 404);

        $blockedSender->delete();

        Inertia::flash('toast', ['title' => 'Sender unblocked', 'description' => "{$blockedSender->email} can send through your Drop link again."]);

        return back();
    }
}
