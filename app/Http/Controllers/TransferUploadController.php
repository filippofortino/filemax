<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\PublishTransfer;
use App\Http\Resources\TransferResource;
use App\Models\Transfer;
use Illuminate\Http\JsonResponse;

final class TransferUploadController
{
    public function store(Transfer $transfer, PublishTransfer $publishTransfer): JsonResponse
    {
        $transfer = $publishTransfer->handle($transfer);

        return response()->json(['transfer' => new TransferResource($transfer), 'url' => url('/t/'.$transfer->token)]);
    }
}
