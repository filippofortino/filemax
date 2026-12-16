<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Locale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The language switch at the foot of public pages, for people without an account: remembered for a year. */
final class LocaleController
{
    public function __invoke(Request $request): RedirectResponse
    {
        /** @var array{locale: string} $validated */
        $validated = $request->validate(['locale' => ['required', Rule::enum(Locale::class)]]);

        return back()->withCookie(cookie('locale', $validated['locale'], 60 * 24 * 365));
    }
}
