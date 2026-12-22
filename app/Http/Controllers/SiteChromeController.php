<?php

namespace App\Http\Controllers;

use App\Builder\BlockLinks;
use App\Models\Page;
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
            'pages' => $site->pages()->oldest('id')->get(['id', 'title', 'show_in_header', 'show_in_footer'])
                ->map(fn (Page $page) => [
                    'title' => $page->title,
                    'url' => route('pages.preview', [$site, $page], absolute: false),
                    'header' => $page->show_in_header,
                    'footer' => $page->show_in_footer,
                ]),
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
            'headerLayout' => ['sometimes', 'string', 'in:split,centered,middle'],
            'headerTone' => ['sometimes', 'string', 'in:page,accent,dark'],
            'headerSticky' => ['sometimes', 'boolean'],
            'headerHidden' => ['sometimes', 'boolean'],
            'headerTitleHidden' => ['sometimes', 'boolean'],
            'headerButton' => ['sometimes', 'nullable', 'array:label,url'],
            'headerButton.label' => ['required_with:headerButton', 'string', 'max:40'],
            'headerButton.url' => ['required_with:headerButton', 'string', 'max:2048', BlockLinks::link()],
            'footerLayout' => ['sometimes', 'string', 'in:simple,centered,columns'],
            'footerTone' => ['sometimes', 'string', 'in:page,accent,dark'],
            'footerCopyright' => ['sometimes', 'boolean'],
            'socialLinks' => ['sometimes', 'array', 'list', 'max:8'],
            'socialLinks.*' => ['required', 'array:label,url'],
            'socialLinks.*.label' => ['required', 'string', 'max:80'],
            'socialLinks.*.url' => ['required', 'string', 'max:2048', BlockLinks::link()],
        ]);

        if ($input['logoId'] !== null && $site->images()->whereKey($input['logoId'])->value('id') !== $input['logoId']) {
            throw ValidationException::withMessages(['logoId' => 'Choose an image from this website’s media library.']);
        }

        // A header that shows neither a logo nor a title would be an empty bar.
        if (($input['headerTitleHidden'] ?? false) && ! ($input['headerHidden'] ?? false) && $input['logoId'] === null) {
            throw ValidationException::withMessages(['headerTitleHidden' => 'Choose a logo before hiding the website title.']);
        }

        /** @var Chrome $chrome */
        $chrome = ['showNavigation' => (bool) $input['showNavigation']] + $input;
        foreach (['headerSticky', 'headerHidden', 'headerTitleHidden', 'footerCopyright'] as $flag) {
            if (array_key_exists($flag, $chrome)) {
                $chrome[$flag] = (bool) $chrome[$flag];
            }
        }
        $site->chrome = $chrome;
        $site->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Header and footer saved.']);

        return to_route('site-chrome.edit', $site);
    }
}
