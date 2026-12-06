<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** The one answer for a paused, unknown, held or reserved handle, which names no owner or organization. */
final class UnavailableDropLinkResponse implements Responsable
{
    /** @param Request $request */
    public function toResponse($request): Response
    {
        $response = Inertia::render('shared/unavailable', ['reason' => 'link'])->toResponse($request)->setStatusCode(404);
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
