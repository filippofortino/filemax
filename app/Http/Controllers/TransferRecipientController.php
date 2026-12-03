<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\SendTransfer;
use App\Http\Requests\StoreTransferRecipientsRequest;
use App\Models\Transfer;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final class TransferRecipientController
{
    public function store(StoreTransferRecipientsRequest $request, Transfer $transfer, SendTransfer $sendTransfer): RedirectResponse
    {
        /** @var list<string> $emails */
        $emails = $request->validated('emails');
        $sendTransfer->handle($request->user() ?? abort(403), $transfer, $emails);

        $sent = count($emails);
        Inertia::flash('toast', [
            'title' => $sent === 1 ? "Sent to {$emails[0]}" : "Sent to {$sent} people",
            'description' => 'You’ll see who opens it on the transfer page.',
        ]);

        return back();
    }
}
