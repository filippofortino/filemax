<?php

declare(strict_types=1);

use App\Http\Controllers\DropLinkPageController;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Route;

Route::domain(Config::string('filemax.drop_domain'))->group(function (): void {
    Route::redirect('/', Config::string('app.url'));
    // Handles that are also app pages stay with the app, so `/login` here behaves as it does on the main host.
    Route::get('/{handle}', DropLinkPageController::class)
        ->where('handle', '(?!(?:login|logout|register|forgot-password|reset-password|welcome|switch-account|organization|account|docs|drops|secrets|storage|transfers|up)$)[A-Za-z0-9-]+')
        ->name('drop-link.show');
});
