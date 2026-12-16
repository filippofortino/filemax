<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\TurnOffDropLink;
use App\Actions\TurnOnDropLink;
use App\Actions\UpdateDropLink;
use App\Http\Requests\DropLinkRequest;
use App\Http\Resources\DropLinkResource;
use App\Models\Drop;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Inertia\Inertia;
use Inertia\Response;

final class DropLinkController
{
    public function create(Request $request): Response|RedirectResponse
    {
        $user = $request->user() ?? abort(403);

        if ($user->dropLink()->exists()) {
            return to_route('drops.index');
        }

        return Inertia::render('drops/link/create', [
            'fileTypes' => Drop::FILE_TYPES,
            'organizations' => $user->organizations()->orderBy('name')->get(['organizations.id', 'organizations.name']),
            'defaults' => [
                'organization_id' => $user->currentOrganization()->id,
                'title' => __('Send files to :name', ['name' => explode(' ', mb_trim($user->name))[0]]),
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

        Inertia::flash('toast', ['title' => __('Your Drop link is on'), 'description' => __('People can send you files at :address.', ['address' => Config::string('filemax.drop_domain')."/{$drop->handle}"])]);

        return to_route('drops.index');
    }

    public function edit(Request $request): Response
    {
        $user = $request->user() ?? abort(403);
        $link = $user->dropLink ?? abort(404);

        return Inertia::render('drops/link/edit', [
            'link' => new DropLinkResource($link->load('organization'))->resolve($request),
            'fileTypes' => Drop::FILE_TYPES,
            'organizations' => $user->organizations()->orderBy('name')->get(['organizations.id', 'organizations.name']),
            'dropDomain' => config('filemax.drop_domain'),
        ]);
    }

    public function update(DropLinkRequest $request, UpdateDropLink $update): RedirectResponse
    {
        $link = ($request->user() ?? abort(403))->dropLink ?? abort(404);
        /** @var array{handle: string, organization_id: string, title: string, instructions?: ?string, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: list<string>, extensions?: list<string>, require_email_code: bool, daily_limit: int, sender_daily_limit: int, notify_each_upload: bool} $data */
        $data = $request->validated();
        $update->handle($link, $data);

        Inertia::flash('toast', ['title' => __('Settings saved')]);

        return back();
    }

    public function destroy(Request $request, TurnOffDropLink $turnOff): RedirectResponse
    {
        $link = ($request->user() ?? abort(403))->dropLink ?? abort(404);
        $handle = $link->handle;
        $turnOff->handle($link);

        Inertia::flash('toast', ['title' => __('Drop link turned off'), 'description' => __('Files you’ve received stay in Received. :address stays reserved for you for 90 days.', ['address' => Config::string('filemax.drop_domain')."/{$handle}"])]);

        return to_route('drops.index');
    }
}
