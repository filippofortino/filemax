<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Responses\UnavailableDropLinkResponse;
use App\Models\Drop;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class SharedDropController
{
    public function show(Request $request, Drop $drop): Response
    {
        if ($drop->personal) {
            return $drop->isOpen() && $drop->handle !== null
                ? redirect()->to((string) $drop->linkUrl())->withHeaders(['X-Robots-Tag' => 'noindex', 'Cache-Control' => 'private, no-store'])
                : (new UnavailableDropLinkResponse)->toResponse($request);
        }

        $response = Inertia::render('shared/drop', [
            'drop' => $drop->publicPageProps($drop->user->settings->show_name_on_transfers),
            'branding' => $drop->organization->branding(),
        ])->toResponse($request);
        $response->setStatusCode($drop->isOpen() ? 200 : 410);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
