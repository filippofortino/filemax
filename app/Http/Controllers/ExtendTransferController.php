<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\ExtendTransfer;
use App\Http\Requests\ExtendTransferRequest;
use App\Models\Transfer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

final class ExtendTransferController
{
    public function __invoke(ExtendTransferRequest $request, Transfer $transfer, ExtendTransfer $extendTransfer): JsonResponse|RedirectResponse
    {
        $transfer = $extendTransfer->handle($transfer, $request->string('expected_expires_at')->toString());

        if ($request->expectsJson()) {
            return response()->json(['expires_at' => $transfer->expires_at?->toIso8601String()]);
        }

        return back();
    }
}
