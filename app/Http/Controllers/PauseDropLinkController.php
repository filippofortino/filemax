<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Inertia\Inertia;

final class PauseDropLinkController
{
    public function store(Request $request): RedirectResponse
    {
        $request->user()?->dropLink?->forceFill(['paused_at' => now()])->save() ?? abort(404);

        Inertia::flash('toast', ['title' => 'Drop link paused', 'description' => 'People who open it see that it isn’t accepting files.']);

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        $link = ($request->user() ?? abort(403))->dropLink ?? abort(404);
        $link->forceFill(['paused_at' => null])->save();

        Inertia::flash('toast', ['title' => 'Drop link is on again', 'description' => Config::string('filemax.drop_domain')."/{$link->handle} accepts files."]);

        return back();
    }
}
