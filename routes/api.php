<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\CurrentUserController;
use Illuminate\Support\Facades\Route;

// Each token is also checked in AppServiceProvider: API access on, still a member of the token's organization.
Route::prefix('v1')->name('api.')->middleware('auth:sanctum')->group(function (): void {
    Route::get('user', CurrentUserController::class)->name('user');
});
