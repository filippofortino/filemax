<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DropBlockedSender;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class DropBlockedSenderController
{
    public function store(Transfer $transfer): RedirectResponse
    {
        Gate::authorize('viewReceived', $transfer);

        $drop = $transfer->drop;
        abort_if($drop === null || ! $drop->personal || $drop->closed_at !== null || $transfer->sender_email === null, 404);

        $email = mb_strtolower(mb_trim($transfer->sender_email));
        $drop->blockedSenders()->firstOrCreate(['email' => $email]);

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
