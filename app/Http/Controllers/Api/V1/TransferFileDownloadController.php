<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\DownloadTransferFile;
use App\Models\Transfer;
use App\Models\TransferFile;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group('Transfers', weight: 1)]
final class TransferFileDownloadController
{
    /**
     * Download a file.
     *
     * Returns a link to the file's bytes, valid for 5 minutes. Works for your transfers, files you received through a Drop,
     * and colleagues' members-only transfers. Counts as a download.
     *
     * @response array{data: array{url: string, expires_at: string}}
     */
    public function store(Request $request, Transfer $transfer, TransferFile $file, DownloadTransferFile $downloadTransferFile): JsonResponse
    {
        $download = $downloadTransferFile->handle($request, $transfer, $file, 'api.transfers.files.content');

        return response()->json(['data' => ['url' => $download['url'], 'expires_at' => $download['expires_at']->toIso8601String()]])
            ->header('Cache-Control', 'no-store');
    }
}
