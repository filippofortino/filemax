<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Drop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class CloseDropController
{
    public function __invoke(Drop $drop): RedirectResponse
    {
        abort_if($drop->personal, 404);
        Gate::authorize('update', $drop);

        $drop->close();

        Inertia::flash('toast', ['title' => __('Drop closed'), 'description' => __('“:title” no longer accepts files. What you’ve received stays in Received.', ['title' => $drop->title])]);

        return back();
    }
}
