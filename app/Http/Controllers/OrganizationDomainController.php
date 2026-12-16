<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrganizationDomainRequest;
use App\Models\OrganizationDomain;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

final class OrganizationDomainController
{
    public function store(StoreOrganizationDomainRequest $request): RedirectResponse
    {
        $organization = ($request->user() ?? abort(403))->currentOrganization();
        $domain = $organization->domains()->create($request->validated());
        Audit::event('domain.added')->on($domain)->details("People who verify an @{$domain->domain} email join as Members")->log();

        Inertia::flash('toast', ['title' => __('Domain added'), 'description' => __('People who verify an @:domain email now join :organization.', ['domain' => $domain->domain, 'organization' => $organization->name])]);

        return back();
    }

    public function destroy(Request $request, OrganizationDomain $domain): RedirectResponse
    {
        $organization = ($request->user() ?? abort(403))->currentOrganization();
        Gate::authorize('update', $organization);
        abort_unless($domain->organization_id === $organization->id, 404);
        $domain->delete();
        Audit::event('domain.removed')->on($domain)->log();

        Inertia::flash('toast', ['title' => __('Domain removed'), 'description' => __('Members who already joined with it stay.')]);

        return back();
    }
}
