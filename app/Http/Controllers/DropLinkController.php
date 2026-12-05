<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\TurnOnDropLink;
use App\Http\Requests\DropLinkRequest;
use App\Models\Drop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DropLinkController
{
    public function create(Request $request): Response|RedirectResponse
    {
        $user = $request->user() ?? abort(403);

        if ($user->dropLink()->exists()) {
            return redirect()->route('drops.index');
        }

        return Inertia::render('drops/link/create', [
            'fileTypes' => Drop::FILE_TYPES,
            'organizations' => $user->organizations()->orderBy('name')->get(['organizations.id', 'organizations.name']),
            'defaults' => [
                'organization_id' => $user->currentOrganization()->id,
                'title' => 'Send files to '.(explode(' ', mb_trim($user->name))[0]),
                'keep_days' => 14,
                'max_file_size' => 2_000_000_000,
                'max_submission_size' => 10_000_000_000,
                'daily_limit' => 20,
                'sender_daily_limit' => 3,
                'require_email_code' => true,
                'notify_each_upload' => false,
            ],
            'dropDomain' => config('filemax.drop_domain'),
        ]);
    }

    public function store(DropLinkRequest $request, TurnOnDropLink $turnOn): RedirectResponse
    {
        /** @var array{handle: string, organization_id: string, title: string, instructions?: ?string, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: list<string>, extensions?: list<string>, require_email_code: bool, daily_limit: int, sender_daily_limit: int, notify_each_upload: bool} $data */
        $data = $request->validated();
        $drop = $turnOn->handle($request->user() ?? abort(403), $data);

        Inertia::flash('toast', ['title' => 'Your Drop link is on', 'description' => 'People can send you files at '.config('filemax.drop_domain')."/{$drop->handle}."]);

        return redirect()->route('drops.index');
    }
}
