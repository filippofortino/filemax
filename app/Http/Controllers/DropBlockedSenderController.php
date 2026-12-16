<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\BlockDropSender;
use App\Models\DropBlockedSender;
use App\Models\Transfer;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class DropBlockedSenderController
{
    public function store(Transfer $transfer, BlockDropSender $block): RedirectResponse
    {
        Gate::authorize('viewReceived', $transfer);
        $email = $block->handle($transfer);

        Inertia::flash('toast', ['title' => __('Sender blocked'), 'description' => __('Nothing :email sends through your Drop link will reach you.', ['email' => $email])]);

        return back();
    }

    public function destroy(Request $request, DropBlockedSender $blockedSender): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $blockedSender->drop->user_id === $user->id, 404);

        $blockedSender->delete();
        Audit::event('drop.sender_unblocked')->on($blockedSender)->in($blockedSender->drop->organization_id)->owner($user)->log();

        Inertia::flash('toast', ['title' => __('Sender unblocked'), 'description' => __(':email can send through your Drop link again.', ['email' => $blockedSender->email])]);

        return back();
    }
}
