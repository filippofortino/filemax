<?php

declare(strict_types=1);

use App\Http\Controllers\AccountSettingsController;
use App\Http\Controllers\ActivityExportController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\CliAuthorizationController;
use App\Http\Controllers\CliStatusController;
use App\Http\Controllers\SwitchAccountController;
use Illuminate\Support\Facades\Route;

// The CLI sends the browser here once it has its answer, so these work signed out too.
Route::get('cli/signed-in', CliStatusController::class)->defaults('reason', 'signed-in')->name('cli.signed-in');
Route::get('cli/cancelled', CliStatusController::class)->defaults('reason', 'cancelled')->name('cli.cancelled');
Route::post('switch-account', SwitchAccountController::class)->middleware('auth')->name('account.switch');
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('account/settings', [AccountSettingsController::class, 'show'])->name('account.settings');
    Route::get('account/settings/notifications', [AccountSettingsController::class, 'show'])
        ->defaults('section', 'notifications')->name('account.settings.notifications');
    Route::get('account/settings/storage', [AccountSettingsController::class, 'show'])
        ->defaults('section', 'storage')->name('account.settings.storage');
    Route::get('account/settings/security', [AccountSettingsController::class, 'show'])
        ->defaults('section', 'security')->middleware('password.confirm')->name('account.settings.security');
    Route::get('account/settings/activity', [AccountSettingsController::class, 'show'])
        ->defaults('section', 'activity')->name('account.settings.activity');
    Route::get('account/activity/export', ActivityExportController::class)->middleware('throttle:10,1')->name('account.activity.export');
    Route::put('account/settings', [AccountSettingsController::class, 'update'])->name('account.settings.update');

    Route::get('account/settings/tokens', [AccountSettingsController::class, 'show'])
        ->defaults('section', 'tokens')->middleware(['password.confirm', 'cache.headers:private;no_store'])->name('account.settings.tokens');
    Route::post('account/tokens', [ApiTokenController::class, 'store'])->middleware(['password.confirm', 'throttle:20,1'])->name('account.tokens.store');

    Route::get('cli/authorize', [CliAuthorizationController::class, 'create'])->middleware(['password.confirm', 'cache.headers:private;no_store'])->name('cli.authorize');
    Route::post('cli/authorize', [CliAuthorizationController::class, 'store'])->middleware(['password.confirm', 'throttle:20,1'])->name('cli.authorize.store');
    Route::delete('account/tokens/{token}', [ApiTokenController::class, 'destroy'])->whereNumber('token')->name('account.tokens.destroy');
});
