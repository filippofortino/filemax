<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Services\AuditLog;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A person's own Activity as a CSV file. */
final class ActivityExportController
{
    public function __invoke(Request $request): StreamedResponse
    {
        $user = $request->user() ?? abort(403);
        $filters = AuditLog::filters($request);
        $events = AuditEvent::visibleTo($user, $filters['mode']);

        return AuditLog::download(
            AuditLog::apply($events, $filters, $request->query('scope') === 'all'),
            'filemax-activity-'.now()->format('Y-m-d').'.csv',
        );
    }
}
