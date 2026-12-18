<?php

namespace App\Http\Controllers;

use App\Builder\BlockLinks;
use App\Models\Site;
use App\SiteDesign\GuidedSetup;
use App\SiteDesign\PageTemplates;
use App\SiteDesign\SiteDesign;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SiteSetupController extends Controller
{
    public function show(Site $site): Response|RedirectResponse
    {
        Gate::authorize('update', $site);
        if (! GuidedSetup::available($site)) {
            return to_route('sites.show', $site);
        }

        return Inertia::render('sites/setup', [
            'site' => $site->only('id', 'name'),
            'goals' => GuidedSetup::GOALS,
            'purposes' => array_map(fn (array $purpose) => Arr::only($purpose, ['label', 'services', 'portfolio']), GuidedSetup::PURPOSES),
            'pageChoices' => array_map(
                fn (string $id) => ['id' => $id] + PageTemplates::TYPES[$id],
                GuidedSetup::PAGES,
            ),
        ]);
    }

    public function store(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $input = $request->validate([
            'purpose' => ['required', Rule::in(array_keys(GuidedSetup::PURPOSES))],
            'description' => ['required', 'string', 'min:20', 'max:4000'],
            'offerings' => ['nullable', 'string', 'max:1200'],
            'location' => ['nullable', 'string', 'max:200'],
            'differentiators' => ['nullable', 'string', 'max:800'],
            'story' => ['nullable', 'string', 'max:4000'],
            'phone' => [Rule::requiredIf($request->input('goal') === 'call'), 'nullable', 'string', 'regex:'.BlockLinks::PHONE],
            'address' => ['nullable', 'string', 'max:500'],
            'hours' => ['nullable', 'string', 'max:800'],
            'goal' => ['required', Rule::in(array_keys(GuidedSetup::GOALS))],
            'pages' => ['sometimes', 'array', 'list'],
            'pages.*' => ['distinct', Rule::in(GuidedSetup::PAGES)],
            'theme' => ['required', 'array:accent,surface,headingFont,bodyFont,radius,rhythm'],
            'theme.accent' => ['required', 'string', 'regex:/^#[a-f0-9]{6}$/iD'],
            'theme.surface' => ['required', 'string', 'regex:/^#[a-f0-9]{6}$/iD'],
            'theme.headingFont' => ['required', Rule::in(SiteDesign::FONTS)],
            'theme.bodyFont' => ['required', Rule::in(array_diff(SiteDesign::FONTS, SiteDesign::HEADING_ONLY_FONTS))],
            'theme.radius' => ['required', Rule::in(SiteDesign::RADII)],
            'theme.rhythm' => ['required', Rule::in(SiteDesign::RHYTHMS)],
        ], ['phone.required' => 'Add a phone number so visitors can call you.'], ['description' => 'website description']);
        // Empty answers already arrive as null through the request middleware.
        $answers = [
            'purpose' => $request->string('purpose')->toString(),
            'description' => $request->string('description')->toString(),
            'offerings' => $input['offerings'] ?? null,
            'location' => $input['location'] ?? null,
            'differentiators' => $input['differentiators'] ?? null,
            'story' => $input['story'] ?? null,
            'phone' => $input['phone'] ?? null,
            'address' => $input['address'] ?? null,
            'hours' => $input['hours'] ?? null,
            'goal' => $request->string('goal')->toString(),
            'pages' => array_values($request->array('pages')),
            'theme' => Arr::only($request->array('theme'), ['accent', 'surface', 'headingFont', 'bodyFont', 'radius', 'rhythm']),
        ];

        $applied = DB::transaction(function () use ($site, $answers): bool {
            $current = Site::query()->lockForUpdate()->findOrFail($site->id);
            if (! GuidedSetup::available($current)) {
                return false;
            }
            GuidedSetup::apply($current, $answers);

            return true;
        });

        Inertia::flash('toast', $applied
            ? ['type' => 'success', 'message' => 'Your website draft is ready. Nothing is public until you publish.']
            : ['type' => 'error', 'message' => 'This website already has changes, so setup did not replace them.']);

        return to_route('sites.show', $site);
    }
}
