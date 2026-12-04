<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\ExtendTransfer;
use App\Http\Requests\ExtendTransferRequest;
use App\Http\Resources\TransferResource;
use App\Models\Transfer;
use Dedoc\Scramble\Attributes\Group;

#[Group('Transfers', weight: 1)]
final class ExtendTransferController
{
    /**
     * Extend a transfer.
     *
     * Adds 7 days. Available in the last 7 days before expiry and for 30 days after. Send the `expires_at` you last read,
     * so two extensions at once don't add 14 days.
     */
    public function __invoke(ExtendTransferRequest $request, Transfer $transfer, ExtendTransfer $extendTransfer): TransferResource
    {
        $transfer = $extendTransfer->handle($transfer, $request->string('expected_expires_at')->toString());

        return new TransferResource($transfer->load(['files', 'organization']));
    }
}
