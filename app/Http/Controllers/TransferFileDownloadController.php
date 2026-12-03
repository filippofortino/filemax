<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\DownloadTransferFile;
use App\Models\Transfer;
use App\Models\TransferFile;
use App\Services\TransferStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class TransferFileDownloadController
{
    public function store(Request $request, Transfer $transfer, TransferFile $file, DownloadTransferFile $downloadTransferFile): JsonResponse
    {
        $download = $downloadTransferFile->handle($request, $transfer, $file, 'shared.files.content');

        return response()->json(['url' => $download['url']])->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, Transfer $transfer, TransferFile $file, TransferStorage $storage): Response
    {
        Gate::forUser($request->user())->authorize('download', $transfer);
        abort_unless($file->status === 'ready', 404);

        return $storage->disk()->download($file->path, $file->safeName(), [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
