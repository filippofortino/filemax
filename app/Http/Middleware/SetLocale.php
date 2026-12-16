<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Locale;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/** Speaks each person's language: their setting once signed in, else the one picked on a public page or the browser's. */
final class SetLocale
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Accounts made before languages existed take their browser's on their next visit.
        if ($user instanceof User && Locale::tryFrom((string) $user->locale) === null) {
            $user->forceFill(['locale' => Locale::forGuest($request)->value])->saveQuietly();
        }

        App::setLocale($user instanceof User ? (string) $user->locale : Locale::forGuest($request)->value);

        return $next($request);
    }
}
