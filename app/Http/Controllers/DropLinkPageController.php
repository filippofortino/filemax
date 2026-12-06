<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Responses\UnavailableDropLinkResponse;
use App\Models\Drop;
use App\Models\DropHandleHold;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

final class DropLinkPageController
{
    public function __invoke(Request $request, string $handle): Response
    {
        $lower = Str::lower($handle);
        if ($lower !== $handle) {
            return $this->private(to_route('drop-link.show', $lower));
        }

        $link = Drop::query()->where('personal', true)->whereNull('closed_at')->where('handle', $lower)->first();
        if ($link?->isOpen() === true) {
            $response = Inertia::render('shared/drop', [
                'drop' => [
                    ...$link->publicPageProps(showOwner: true),
                    'personal' => true,
                    'handle' => $link->handle,
                    'domain' => config('filemax.drop_domain'),
                    'require_email_code' => $link->require_email_code,
                    'verified_email' => $request->session()->get('drop_senders.'.$link->id),
                    'limit_reached' => $link->daily_limit !== null && $link->submissionsToday() >= $link->daily_limit ? 'link' : null,
                ],
                'branding' => $link->organization->branding(),
            ])->toResponse($request);

            return $this->private($response);
        }

        if ($link === null) {
            // A rename leaves a hold pointing at the link; it forwards only while that link still takes files.
            $forward = DropHandleHold::query()->where('handle', $lower)->where('expires_at', '>', now())->whereNotNull('drop_id')->first()?->drop;
            if ($forward?->personal === true && $forward->isOpen() && $forward->handle !== null) {
                return $this->private(redirect()->to((string) $forward->linkUrl()));
            }
        }

        return (new UnavailableDropLinkResponse)->toResponse($request);
    }

    private function private(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
