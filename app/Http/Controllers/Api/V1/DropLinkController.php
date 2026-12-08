<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\TurnOffDropLink;
use App\Actions\TurnOnDropLink;
use App\Actions\UpdateDropLink;
use App\Http\Requests\DropLinkRequest;
use App\Http\Resources\DropLinkResource;
use App\Models\Drop;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[Group('Drops', weight: 4)]
final class DropLinkController
{
    /**
     * Get your Drop link.
     *
     * Your permanent link anyone can send files to, with today's uploads and blocked senders.
     * 404 when it's off or receives into another organization than the token's.
     */
    public function show(Request $request): DropLinkResource
    {
        return new DropLinkResource($this->link($request));
    }

    /**
     * Turn on your Drop link.
     *
     * `organization_id` must be the token's organization. Check a handle first with the handle endpoint.
     * 409 when you already have a Drop link.
     */
    public function store(DropLinkRequest $request, TurnOnDropLink $turnOn): DropLinkResource
    {
        $user = $request->user() ?? abort(403);
        $data = $this->validated($request, $user);

        try {
            $link = $turnOn->handle($user, $data);
        } catch (HttpResponseException) {
            abort(409, 'You already have a Drop link.');
        }

        /** @status 201 */
        return new DropLinkResource($link->load('organization'));
    }

    /**
     * Update your Drop link.
     *
     * Takes the same fields as turning it on. A new handle keeps the old one reserved for you for 90 days.
     */
    public function update(DropLinkRequest $request, UpdateDropLink $update): DropLinkResource
    {
        $user = $request->user() ?? abort(403);
        $link = $this->link($request);
        $data = $this->validated($request, $user);

        return new DropLinkResource($update->handle($link, $data, $user->currentOrganization())->load('organization'));
    }

    /**
     * Turn off your Drop link.
     *
     * Files you've received stay. The handle stays reserved for you for 90 days.
     */
    public function destroy(Request $request, TurnOffDropLink $turnOff): Response
    {
        $turnOff->handle($this->link($request), ($request->user() ?? abort(403))->currentOrganization());

        return response()->noContent();
    }

    /**
     * @throws NotFoundHttpException when there's no Drop link in the token's organization.
     */
    private function link(Request $request): Drop
    {
        return ($request->user() ?? abort(403))->dropLinkInCurrentOrganization() ?? abort(404);
    }

    /** @return array{handle: string, organization_id: string, title: string, instructions?: ?string, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: list<string>, extensions?: list<string>, require_email_code: bool, daily_limit: int, sender_daily_limit: int, notify_each_upload: bool} */
    private function validated(DropLinkRequest $request, User $user): array
    {
        /** @var array{handle: string, organization_id: string, title: string, instructions?: ?string, keep_days: int, max_file_size?: ?int, max_submission_size?: ?int, file_types?: list<string>, extensions?: list<string>, require_email_code: bool, daily_limit: int, sender_daily_limit: int, notify_each_upload: bool} $data */
        $data = $request->validated();

        // A token manages the link only in its own organization, so it can't put the link where it would lose it.
        if ($data['organization_id'] !== $user->currentOrganization()->id) {
            throw ValidationException::withMessages(['organization_id' => 'Use the token’s organization.']);
        }

        return $data;
    }
}
