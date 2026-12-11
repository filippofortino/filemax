<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Transfer;
use App\Models\TransferFile;
use App\Services\Audit;
use App\Services\TransferStorage;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

final readonly class DownloadTransferFile
{
    public function __construct(private TransferStorage $storage) {}

    /**
     * Counts the download and returns a short-lived link to the file: presigned on S3, or the signed `$contentRoute` on a local disk.
     *
     * @return array{url: string, expires_at: CarbonInterface}
     */
    public function handle(Request $request, Transfer $transfer, TransferFile $file, string $contentRoute): array
    {
        $transfer = DB::transaction(function () use ($request, $transfer, $file): Transfer {
            $transfer = Transfer::query()->lockForUpdate()->findOrFail($transfer->id);
            Gate::forUser($request->user())->authorize('download', $transfer);
            abort_unless($file->status === 'ready', 404);
            $transfer->recordDownload($request->user());
            $file->increment('download_count');
            $transfer->recordActivity($request, 'downloaded', $file);
            $transfer->audit($request, 'transfer.downloaded', $file->original_name, Audit::bytes($file->size));

            return $transfer;
        }, attempts: 5);

        $expires = now()->addMinutes(5)->min($transfer->expires_at);
        $url = $this->storage->isRemote()
            ? $this->storage->disk()->temporaryUrl($file->path, $expires, [
                'ResponseContentDisposition' => HeaderUtils::makeDisposition('attachment', $file->safeName(), str_replace('%', '', Str::ascii($file->safeName())) ?: 'download'),
                'ResponseContentType' => 'application/octet-stream',
            ])
            : URL::temporarySignedRoute($contentRoute, $expires, ['transfer' => $transfer, 'file' => $file]);

        return ['url' => $url, 'expires_at' => $expires];
    }
}
