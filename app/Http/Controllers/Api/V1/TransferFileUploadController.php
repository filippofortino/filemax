<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\TransferFileResource;
use App\Jobs\GenerateFilePreview;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Services\TransferStorage;
use App\Services\TransferUploadMutation;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Uploads', weight: 2)]
final class TransferFileUploadController
{
    /**
     * Complete a file.
     *
     * Call once every part of the file is uploaded. Completing a file twice is harmless.
     *
     * @response array{data: TransferFileResource}
     */
    public function store(Transfer $transfer, TransferFile $file, TransferStorage $storage, TransferUploadMutation $mutation): JsonResponse
    {
        return $mutation->run($transfer, $file, function (TransferFile $file) use ($storage): JsonResponse {
            $storage->complete($file);
            dispatch(new GenerateFilePreview($file->id))->afterCommit();

            return new TransferFileResource($file)->response();
        });
    }
}
