<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Drop;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

final class PauseDropLinkController
{
    public function store(Request $request): RedirectResponse
    {
        $this->setPaused($request, true);

        Inertia::flash('toast', ['title' => __('Drop link paused'), 'description' => __('People who open it see that it isn’t accepting files.')]);

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        $link = $this->setPaused($request, false);

        Inertia::flash('toast', ['title' => __('Drop link is on again'), 'description' => __(':address accepts files.', ['address' => Config::string('filemax.drop_domain')."/{$link->handle}"])]);

        return back();
    }

    /** Reads and writes under one lock, so two clicks at once record the change only once. */
    private function setPaused(Request $request, bool $paused): Drop
    {
        $user = $request->user() ?? abort(403);

        return DB::transaction(function () use ($user, $paused): Drop {
            $link = $user->dropLink()->lockForUpdate()->first() ?? abort(404);
            // The other Drop link actions change the user's loaded link in place; keep it in step the same way.
            $user->setRelation('dropLink', $link);
            if (($link->paused_at !== null) !== $paused) {
                $link->forceFill(['paused_at' => $paused ? now() : null])->save();
                Audit::event($paused ? 'droplink.paused' : 'droplink.resumed')->on($link)->log();
            }

            return $link;
        });
    }
}
