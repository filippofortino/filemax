<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\SignTransferPartsRequest;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Services\TransferStorage;
use App\Services\TransferUploadMutation;
use Illuminate\Http\JsonResponse;

final class TransferUploadPartController
{
    /**
     * Sign upload parts.
     *
     * Returns where to `PUT` each part, valid for 10 minutes. Part `n` is bytes `(n-1) × part_size` up to `n × part_size`
     * (or the end of the file). Skip parts marked `completed`: that's how an interrupted upload resumes.
     *
     * @response array{data: list<array{part: int, url: string, method: 'PUT', headers: array<string, string>, completed: bool}>}
     */
    public function store(SignTransferPartsRequest $request, Transfer $transfer, TransferFile $file, TransferStorage $storage, TransferUploadMutation $mutation): JsonResponse
    {
        return $mutation->run($transfer, $file, fn (TransferFile $file): JsonResponse => response()->json([
            'data' => $storage->signParts($file, $request->parts(), 'api.transfers.files.parts.upload'),
        ]));
    }
}
