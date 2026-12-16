<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateOrganizationBrandingRequest;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Image;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

/** How recipient pages look for links sent from the current organization. */
final class OrganizationBrandingController
{
    public function update(UpdateOrganizationBrandingRequest $request): RedirectResponse
    {
        $organization = ($request->user() ?? abort(403))->currentOrganization();
        $oldPath = $organization->wordmark_path;
        $labels = ['brand_color' => 'Color', 'welcome_message' => 'Welcome note', 'footer_text' => 'Footer text', 'footer_url' => 'Footer link'];
        $before = $organization->only(array_keys($labels));
        $wordmark = $request->file('wordmark');

        if ($wordmark instanceof UploadedFile) {
            try {
                // WebP keeps the PNG's transparency; 240 px tall stays sharp at the 24 px it is shown, on any screen.
                $path = Image::fromUpload($wordmark)->orient()->scale(1200, 240)->toWebp()->quality(85)->store('logos');
            } catch (Throwable $throwable) {
                report($throwable);
                $path = false;
            }

            if ($path === false) {
                throw ValidationException::withMessages(['wordmark' => __('The full logo could not be saved. Please try another image.')]);
            }

            $organization->forceFill(['wordmark_path' => $path]);
        } elseif ($request->boolean('remove_wordmark')) {
            $organization->forceFill(['wordmark_path' => null]);
        }

        // Only the fields sent change, so a request with just a logo keeps the rest.
        foreach (['brand_color', 'welcome_message', 'footer_text', 'footer_url'] as $field) {
            if ($request->has($field)) {
                $organization->setAttribute($field, $request->validated($field));
            }
        }

        if ($organization->brand_color !== null) {
            $organization->setAttribute('brand_color', mb_strtoupper($organization->brand_color));
        }

        $organization->save();

        $audit = Audit::event('organization.branding_changed')->on($organization);
        foreach ($labels as $field => $label) {
            $audit->changes([$label => [$before[$field], $organization->getAttribute($field)]]);
        }
        if ($oldPath !== $organization->wordmark_path) {
            $audit->changes(['Full logo' => [$oldPath === null ? null : 'Uploaded', $organization->wordmark_path === null ? null : ($oldPath === null ? 'Uploaded' : 'Replaced')]]);
        }
        if ($audit->changed() > 0) {
            $audit->log();
        }

        // The route runs in a transaction; a rolled-back save must still find its old file.
        if ($oldPath !== null && $oldPath !== $organization->wordmark_path) {
            DB::afterCommit(fn (): bool => Storage::delete($oldPath));
        }

        Inertia::flash('toast', ['title' => __('Branding saved')]);

        return back();
    }
}
