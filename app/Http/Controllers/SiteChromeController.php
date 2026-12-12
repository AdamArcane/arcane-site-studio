<?php

namespace App\Http\Controllers;

use App\Builder\BlockLinks;
use App\Models\Site;
use App\SiteDesign\SiteDesign;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** @phpstan-import-type Chrome from Site */
class SiteChromeController extends Controller
{
    public function edit(Site $site): Response
    {
        Gate::authorize('view', $site);

        return Inertia::render('sites/chrome', [
            'site' => $site->only('id', 'name'),
            'chrome' => $site->chrome ?? [
                'logoId' => null, 'logoAlt' => null, 'showNavigation' => true,
                'navigation' => [], 'footerText' => null, 'footerLinks' => [], 'phone' => null,
            ],
            'design' => SiteDesign::forDocument($site, ['content' => []], editing: true),
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);

        $input = $request->validate([
            'logoId' => ['present', 'nullable', 'uuid'],
            'logoAlt' => ['present', 'nullable', 'string', 'max:250'],
            'showNavigation' => ['required', 'boolean'],
            'navigation' => ['present', 'array', 'list', 'max:12'],
            'navigation.*' => ['required', 'array:label,url'],
            'navigation.*.label' => ['required', 'string', 'max:80'],
            'navigation.*.url' => ['required', 'string', 'max:2048', BlockLinks::link()],
            'footerText' => ['present', 'nullable', 'string', 'max:500'],
            'footerLinks' => ['present', 'array', 'list', 'max:12'],
            'footerLinks.*' => ['required', 'array:label,url'],
            'footerLinks.*.label' => ['required', 'string', 'max:80'],
            'footerLinks.*.url' => ['required', 'string', 'max:2048', BlockLinks::link()],
            'phone' => ['present', 'nullable', 'string', 'regex:'.BlockLinks::PHONE],
        ]);

        if ($input['logoId'] !== null && $site->images()->whereKey($input['logoId'])->value('id') !== $input['logoId']) {
            throw ValidationException::withMessages(['logoId' => 'Choose an image from this website’s media library.']);
        }

        /** @var Chrome $chrome */
        $chrome = ['showNavigation' => (bool) $input['showNavigation']] + $input;
        $site->chrome = $chrome;
        $site->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Header and footer saved.']);

        return to_route('site-chrome.edit', $site);
    }
}
