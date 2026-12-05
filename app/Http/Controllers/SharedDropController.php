<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Drop;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class SharedDropController
{
    /**
     * The Drop as the public page sees it. Like transfers and secrets, the owner's name and photo follow their privacy setting.
     *
     * @return array<string, mixed>
     */
    public static function dropProps(Drop $drop, bool $showOwner): array
    {
        $owner = $showOwner ? $drop->user : null;

        return [
            'token' => $drop->token,
            'title' => $drop->title,
            'instructions' => $drop->instructions,
            'owner' => $owner ? ['name' => $owner->name, 'avatar_url' => $owner->avatarUrl()] : null,
            'organization' => $drop->organization->publicName(),
            'open' => $drop->isOpen(),
            'closes_at' => $drop->closes_at?->toIso8601String(),
            'closed_at' => $drop->closedAt()?->toIso8601String(),
            'closed_early' => $drop->closed_at !== null,
            'max_file_size' => $drop->maxFileSize(),
            'max_submission_size' => $drop->max_submission_size,
            'file_types' => $drop->file_types ?? [],
            'extensions' => $drop->extensions ?? [],
            'accepted_extensions' => $drop->acceptedExtensions(),
        ];
    }

    public function show(Request $request, Drop $drop): Response
    {
        if ($drop->personal) {
            return $drop->isOpen() && $drop->handle !== null
                ? redirect()->to((string) $drop->linkUrl())->withHeaders(['X-Robots-Tag' => 'noindex', 'Cache-Control' => 'private, no-store'])
                : DropLinkPageController::unavailable($request);
        }

        $response = Inertia::render('shared/drop', [
            'drop' => self::dropProps($drop, $drop->user->settings->show_name_on_transfers),
            'branding' => $drop->organization->branding(),
        ])->toResponse($request);
        $response->setStatusCode($drop->isOpen() ? 200 : 410);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
