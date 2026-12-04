<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\SendTransfer;
use App\Http\Requests\StoreTransferRecipientsRequest;
use App\Models\Transfer;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Response;

#[Group('Transfers', weight: 1)]
final class TransferRecipientController
{
    /**
     * Email a transfer.
     *
     * Sends each address its own link, so you can see who opened it. Up to 10 addresses per request and 50 emails an hour.
     */
    public function store(StoreTransferRecipientsRequest $request, Transfer $transfer, SendTransfer $sendTransfer): Response
    {
        /** @var list<string> $emails */
        $emails = $request->validated('emails');
        $sendTransfer->handle($request->user() ?? abort(403), $transfer, $emails);

        return response()->noContent();
    }
}
