<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\CliTokenController;
use App\Http\Controllers\Api\V1\CloseDropController;
use App\Http\Controllers\Api\V1\CurrentTokenController;
use App\Http\Controllers\Api\V1\CurrentUserController;
use App\Http\Controllers\Api\V1\DropBlockedSenderController;
use App\Http\Controllers\Api\V1\DropController;
use App\Http\Controllers\Api\V1\DropHandleController;
use App\Http\Controllers\Api\V1\DropLinkController;
use App\Http\Controllers\Api\V1\ExtendTransferController;
use App\Http\Controllers\Api\V1\PauseDropLinkController;
use App\Http\Controllers\Api\V1\ReceivedController;
use App\Http\Controllers\Api\V1\SecretController;
use App\Http\Controllers\Api\V1\TransferController;
use App\Http\Controllers\Api\V1\TransferFileDownloadController;
use App\Http\Controllers\Api\V1\TransferFileUploadController;
use App\Http\Controllers\Api\V1\TransferRecipientController;
use App\Http\Controllers\Api\V1\TransferUploadController;
use App\Http\Controllers\Api\V1\TransferUploadPartController;
use App\Http\Controllers\TransferFileDownloadController as WebTransferFileDownloadController;
use App\Http\Controllers\TransferUploadPartController as WebTransferUploadPartController;
use Illuminate\Support\Facades\Route;

// The CLI's browser sign-in ends here, before it holds a token.
Route::post('v1/cli/token', [CliTokenController::class, 'store'])->middleware('throttle:20,1')->name('api.cli.token');

// Each token works in its own organization only: see User::currentOrganization() and the Gate::before in AppServiceProvider.
Route::prefix('v1')->name('api.')->middleware('auth:sanctum')->whereUuid(['transfer', 'file', 'drop', 'blockedSender', 'secret'])->group(function (): void {
    Route::get('user', CurrentUserController::class)->name('user');
    Route::delete('user/token', [CurrentTokenController::class, 'destroy'])->name('user.token.destroy');

    Route::get('transfers', [TransferController::class, 'index'])->name('transfers.index');
    Route::get('transfers/{transfer}', [TransferController::class, 'show'])->name('transfers.show');
    Route::post('transfers/{transfer}/files/{file}/download', [TransferFileDownloadController::class, 'store'])->scopeBindings()->name('transfers.files.download');
    // Local disk only: S3 hands out its own signed URLs.
    Route::get('transfers/{transfer}/files/{file}/content', [WebTransferFileDownloadController::class, 'show'])->scopeBindings()->middleware('signed')->name('transfers.files.content');

    Route::get('received', [ReceivedController::class, 'index'])->name('received.index');
    Route::get('received/{transfer}', [ReceivedController::class, 'show'])->name('received.show');

    Route::get('drops', [DropController::class, 'index'])->name('drops.index');
    Route::get('drops/{drop}', [DropController::class, 'show'])->name('drops.show');

    Route::get('drop-link', [DropLinkController::class, 'show'])->name('drop-link.show');
    Route::get('drop-link/handle', DropHandleController::class)->name('drop-link.handle');

    Route::get('secrets', [SecretController::class, 'index'])->name('secrets.index');
    Route::get('secrets/{secret}', [SecretController::class, 'show'])->name('secrets.show');

    Route::middleware('abilities:write')->group(function (): void {
        Route::post('transfers', [TransferController::class, 'store'])->name('transfers.store');
        Route::delete('transfers/{transfer}', [TransferController::class, 'destroy'])->name('transfers.destroy');
        Route::post('transfers/{transfer}/extend', ExtendTransferController::class)->name('transfers.extend');
        Route::post('transfers/{transfer}/recipients', [TransferRecipientController::class, 'store'])->name('transfers.recipients.store');
        Route::post('transfers/{transfer}/finalize', [TransferUploadController::class, 'store'])->name('transfers.finalize');
        Route::scopeBindings()->group(function (): void {
            Route::post('transfers/{transfer}/files/{file}/parts', [TransferUploadPartController::class, 'store'])->name('transfers.files.parts.sign');
            // Local disk only: S3 receives parts directly.
            Route::put('transfers/{transfer}/files/{file}/parts/{part}', [WebTransferUploadPartController::class, 'update'])->whereNumber('part')->name('transfers.files.parts.upload');
            Route::post('transfers/{transfer}/files/{file}/complete', [TransferFileUploadController::class, 'store'])->name('transfers.files.complete');
        });

        Route::delete('received/{transfer}', [ReceivedController::class, 'destroy'])->name('received.destroy');

        Route::post('drops', [DropController::class, 'store'])->name('drops.store');
        Route::post('drops/{drop}/close', CloseDropController::class)->name('drops.close');

        Route::post('drop-link', [DropLinkController::class, 'store'])->name('drop-link.store');
        Route::put('drop-link', [DropLinkController::class, 'update'])->name('drop-link.update');
        Route::delete('drop-link', [DropLinkController::class, 'destroy'])->name('drop-link.destroy');
        Route::post('drop-link/pause', [PauseDropLinkController::class, 'store'])->name('drop-link.pause');
        Route::delete('drop-link/pause', [PauseDropLinkController::class, 'destroy'])->name('drop-link.resume');
        Route::delete('drop-link/blocked/{blockedSender}', [DropBlockedSenderController::class, 'destroy'])->name('drop-link.blocked.destroy');
        Route::post('received/{transfer}/block', [DropBlockedSenderController::class, 'store'])->name('received.block');

        Route::post('secrets', [SecretController::class, 'store'])->name('secrets.store');
        Route::delete('secrets/{secret}', [SecretController::class, 'destroy'])->name('secrets.destroy');
    });
});
