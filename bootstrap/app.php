<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Webauthn\Exception\AuthenticatorResponseVerificationException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->authenticateSessions();
        $middleware->throttleApi();
        $middleware->alias(['abilities' => CheckAbilities::class]);
        $middleware->web(append: [
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
        $middleware->prependToPriorityList(SubstituteBindings::class, HandleInertiaRequests::class);
        // The shared props speak the request's language, so it is chosen first.
        $middleware->prependToPriorityList(HandleInertiaRequests::class, SetLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->map(
            AuthenticatorResponseVerificationException::class,
            fn (): InvalidPasskeyException => InvalidPasskeyException::make('Unable to verify this passkey. Please try again.'),
        );
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
