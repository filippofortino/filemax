<?php

declare(strict_types=1);

use App\Http\Controllers\LocaleController;
use App\Http\Controllers\TransferController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

// The drop domain comes first: its `/` must win over the main domain's, which has no host constraint.
require __DIR__.'/drop-domain.php';

Route::get('/', [TransferController::class, 'create'])
    ->middleware(['auth', 'verified'])->name('home');
Route::get('welcome', fn (): Response => Inertia::render('welcome'))
    ->middleware(['auth', 'verified'])->name('welcome');
Route::put('locale', LocaleController::class)->middleware('throttle:30,1')->name('locale.update');

require __DIR__.'/auth.php';
require __DIR__.'/organizations.php';

require __DIR__.'/transfers.php';
require __DIR__.'/secrets.php';
require __DIR__.'/drops.php';

require __DIR__.'/shared.php';
