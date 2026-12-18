<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\SiteDesign\SiteDesign;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SiteThemeController extends Controller
{
    public function edit(Site $site): Response
    {
        Gate::authorize('view', $site);

        return Inertia::render('sites/theme', [
            'site' => $site->only('id', 'name'),
            'theme' => $site->theme ?? SiteDesign::DEFAULT_THEME,
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $theme = $request->validate([
            'accent' => ['required', 'string', 'regex:/^#[a-f0-9]{6}$/iD'],
            'surface' => ['required', 'string', 'regex:/^#[a-f0-9]{6}$/iD'],
            'headingFont' => ['required', Rule::in(SiteDesign::FONTS)],
            'bodyFont' => ['required', Rule::in(array_diff(SiteDesign::FONTS, SiteDesign::HEADING_ONLY_FONTS))],
            'radius' => ['sometimes', Rule::in(SiteDesign::RADII)],
            'rhythm' => ['sometimes', Rule::in(SiteDesign::RHYTHMS)],
        ]);

        $site->theme = $theme;
        $site->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Site theme saved.']);

        return to_route('site-theme.edit', $site);
    }
}
