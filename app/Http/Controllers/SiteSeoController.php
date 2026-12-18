<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Publishing\PublicAddress;
use App\SiteDesign\SiteDesign;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** The favicon, default search description, and default share image for the whole website. */
class SiteSeoController extends Controller
{
    public const DESCRIPTION_MAX = 300;

    public function edit(Site $site): Response
    {
        Gate::authorize('view', $site);

        return Inertia::render('sites/seo', [
            'site' => $site->only('id', 'name'),
            'seo' => ($site->seo ?? []) + ['faviconId' => null, 'description' => null, 'shareImageId' => null, 'hideFromSearch' => false],
            'design' => SiteDesign::forDocument($site, ['content' => []], editing: true),
            'address' => PublicAddress::for($site),
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);

        $input = $request->validate([
            'faviconId' => ['present', 'nullable', 'uuid'],
            'description' => ['present', 'nullable', 'string', 'max:'.self::DESCRIPTION_MAX],
            'shareImageId' => ['present', 'nullable', 'uuid'],
            'hideFromSearch' => ['required', 'boolean'],
        ], attributes: ['description' => 'search description']);

        // Images are checked against this website, so another account's image ID cannot be borrowed.
        foreach (['faviconId' => 'favicon', 'shareImageId' => 'share image'] as $field => $label) {
            if ($input[$field] !== null && $site->images()->whereKey($input[$field])->value('id') !== $input[$field]) {
                throw ValidationException::withMessages([$field => "Choose a {$label} from this website’s media library."]);
            }
        }

        $site->seo = [
            'faviconId' => $input['faviconId'],
            'description' => filled($input['description']) ? trim($input['description']) : null,
            'shareImageId' => $input['shareImageId'],
            'hideFromSearch' => (bool) $input['hideFromSearch'],
        ];
        $site->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Search and sharing saved.']);

        return to_route('site-seo.edit', $site);
    }
}
