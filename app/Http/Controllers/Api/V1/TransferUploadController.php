<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\PublishTransfer;
use App\Http\Resources\TransferResource;
use App\Models\Transfer;
use Dedoc\Scramble\Attributes\Group;

#[Group('Uploads', weight: 2)]
final class TransferUploadController
{
    /**
     * Finalize a transfer.
     *
     * Creates the link once every file is complete; `url` is what you share. Finalizing again returns the same link.
     */
    public function store(Transfer $transfer, PublishTransfer $publishTransfer): TransferResource
    {
        return new TransferResource($publishTransfer->handle($transfer));
    }
}
