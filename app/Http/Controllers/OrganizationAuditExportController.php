<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Services\Audit;
use App\Services\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The organization's audit log as a CSV file, for its admins. */
final class OrganizationAuditExportController
{
    public function __invoke(Request $request): StreamedResponse
    {
        $user = $request->user() ?? abort(403);
        $organization = $user->currentOrganization();
        Gate::authorize('update', $organization);
        $filters = AuditLog::filters($request);
        $everything = $request->query('scope') === 'all';
        $events = AuditLog::apply(AuditEvent::query()->where('organization_id', $organization->id), $filters, $everything);

        // Recorded first, so the other admins see who downloaded what, and an unfiltered file lists its own export.
        Audit::event('audit.exported')->on($organization)->details(
            Audit::count($events->clone()->count(), 'event'),
            ucfirst(AuditLog::periodLabel($filters)),
            $everything ? 'Everything' : 'As filtered',
        )->log();

        return AuditLog::download($events, 'filemax-audit-log-'.now()->format('Y-m-d').'.csv');
    }
}
