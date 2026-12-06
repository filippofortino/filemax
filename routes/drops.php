<?php

declare(strict_types=1);

use App\Http\Controllers\CloseDropController;
use App\Http\Controllers\DropBlockedSenderController;
use App\Http\Controllers\DropController;
use App\Http\Controllers\DropHandleController;
use App\Http\Controllers\DropLinkController;
use App\Http\Controllers\PauseDropLinkController;
use App\Http\Controllers\ReceivedController;
use App\Http\Middleware\EnsureCurrentOrganization;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::prefix('drops')->name('drops.')->group(function (): void {
        Route::get('/', [DropController::class, 'index'])->name('index');
        Route::get('/create', [DropController::class, 'create'])->name('create');
        Route::post('/', [DropController::class, 'store'])->middleware(EnsureCurrentOrganization::class)->name('store');
        Route::get('/link/create', [DropLinkController::class, 'create'])->name('link.create');
        Route::post('/link', [DropLinkController::class, 'store'])->name('link.store');
        Route::get('/link', [DropLinkController::class, 'edit'])->name('link.edit');
        Route::put('/link', [DropLinkController::class, 'update'])->name('link.update');
        Route::delete('/link', [DropLinkController::class, 'destroy'])->name('link.destroy');
        Route::post('/link/pause', [PauseDropLinkController::class, 'store'])->name('link.pause');
        Route::delete('/link/pause', [PauseDropLinkController::class, 'destroy'])->name('link.resume');
        Route::delete('/link/blocked/{blockedSender}', [DropBlockedSenderController::class, 'destroy'])->name('link.blocked.destroy');
        Route::get('/link/handle', DropHandleController::class)->name('link.handle');
        Route::post('/{drop}/close', CloseDropController::class)->name('close');
    });

    // A tab of My transfers; {transfer} on the transfer routes only matches UUIDs, so "received" never reaches them.
    Route::prefix('transfers/received')->name('received.')->group(function (): void {
        Route::get('/', [ReceivedController::class, 'index'])->name('index');
        Route::get('/{transfer}', [ReceivedController::class, 'show'])->name('show');
        Route::delete('/{transfer}', [ReceivedController::class, 'destroy'])->name('destroy');
        Route::post('/{transfer}/block', [DropBlockedSenderController::class, 'store'])->name('block');
    });
});
