<?php

namespace App\Http\Controllers;

use App\Billing\AiAllowance;
use App\Billing\Billing;
use App\Models\Page;
use App\Models\Site;
use App\Models\User;
use App\Publishing\CustomDomains;
use App\Publishing\PublishingHost;
use App\Publishing\SiteSnapshot;
use App\SiteDesign\SampleImages;
use App\SiteDesign\SiteImageStorage;
use App\SiteDesign\StarterTemplates;
use App\SiteGeneration\WebsiteBrief;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Stripe\Exception\ApiErrorException;
use Throwable;

class SiteController extends Controller
{
    public function index(Request $request): Response
    {
        $free = Billing::websitesBlockingAnother($request->user());

        return Inertia::render('dashboard', [
            // Set when the account has to upgrade before it can add a website.
            'templates' => collect(StarterTemplates::TYPES)->map(fn (array $type, string $id) => ['id' => $id, 'label' => $type['label'], 'description' => $type['description']])->values(),
            'upgradeToAdd' => $free->isEmpty() ? null : ['name' => $free->first()->name, 'count' => $free->count()],
            'sites' => $request->user()->sites()
                ->select(['id', 'name', 'suspended_at'])
                ->withCount('pages')
                ->latest('id')
                ->paginate(24),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'template' => ['nullable', 'string', Rule::in(array_keys(StarterTemplates::TYPES))],
        ]);
        $template = $input['template'] ?? null;
        $created = null;

        try {
            $site = DB::transaction(function () use ($request, $input, $template, &$created): Site {
                // Locked so two requests at once cannot both pass the check.
                $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                if (Billing::websitesBlockingAnother($user)->isNotEmpty()) {
                    throw ValidationException::withMessages(['name' => 'Upgrade your Free website to Plus before adding another.']);
                }

                $site = $created = $user->sites()->create(['name' => $input['name']]);

                if ($template === null) {
                    $site->pages()->create([
                        'title' => 'Home',
                        'slug' => 'home',
                        'content' => [
                            'root' => (object) [],
                            'content' => [[
                                'type' => 'Hero',
                                'props' => [
                                    'id' => 'starter-hero',
                                    'heading' => $site->name,
                                    'body' => 'Introduce your business and tell visitors what you do.',
                                ],
                            ]],
                        ],
                    ]);

                    return $site;
                }

                $site->forceFill([
                    'theme' => StarterTemplates::theme($template),
                    'chrome' => ['logoId' => null, 'logoAlt' => null, 'showNavigation' => true, 'navigation' => [], 'footerText' => null, 'footerLinks' => [], 'phone' => null],
                ])->save();

                $pages = StarterTemplates::pages($template, $site->name, fn (string $style): string => SampleImages::ensure($site, $style)->id);
                foreach ($pages as $page) {
                    $site->pages()->create([
                        'title' => $page['title'],
                        'slug' => $page['slug'],
                        'content' => ['root' => (object) [], 'content' => $page['content']],
                    ]);
                }

                return $site;
            }, 3);
        } catch (Throwable $exception) {
            // Sample images are written to storage before the database commits.
            if ($created !== null && $template !== null) {
                SiteImageStorage::purge($created->user_id, $created->id);
            }

            throw $exception;
        }

        return to_route('sites.show', $site);
    }

    public function show(Request $request, Site $site): Response|RedirectResponse
    {
        Gate::authorize('view', $site);

        $snapshot = $site->publications()->find($site->live_publication_id)?->snapshot;
        $domain = PublishingHost::domain();
        $archived = $request->boolean('archived');
        $pages = $site->pages()->when($archived, fn (Builder $query) => $query->onlyTrashed())
            ->select(['id', 'title', 'slug', 'draft_version', 'seo_title', 'seo_description'])
            ->oldest('id')->paginate(24)->withQueryString();

        // Removing the last entry on a later page must not leave an empty screen.
        if ($pages->isEmpty() && $pages->currentPage() > 1) {
            return redirect($pages->url($pages->lastPage()));
        }

        return Inertia::render('sites/show', [
            'archived' => $archived,
            'generation' => [
                'available' => filled(config('services.openai.key')),
                'hasBrief' => filled($site->website_brief),
                'suspended' => $site->isSuspended(),
                'allowance' => AiAllowance::for($site, AiAllowance::GENERATION),
                'requestKey' => (string) Str::uuid(),
            ],
            'site' => $site->only('id', 'name'),
            'publication' => [
                'domain' => $domain,
                'subdomain' => $site->public_subdomain,
                'requiresSetup' => $snapshot === null,
                'version' => $site->publication_version,
                'pages' => $snapshot === null && $domain !== null
                    ? $site->pages()->oldest('id')->get(['id', 'title', 'slug', 'draft_version'])
                    : [],
            ],
            'pages' => $pages->through(function (Page $page) use ($snapshot): array {
                $index = $snapshot === null ? null : SiteSnapshot::pageIndex($snapshot, $page);

                return $page->only('id', 'title', 'slug', 'draft_version', 'seo_title', 'seo_description') + [
                    'live' => $index !== null,
                    'liveHomepage' => $index !== null && $snapshot['pages'][$index]['slug'] === $snapshot['homepage'],
                ];
            }),
        ]);
    }

    public function settings(Site $site): Response
    {
        Gate::authorize('update', $site);
        $hasGeneratedBrief = WebsiteBrief::generate($site->website_details ?? [], $site->name) !== null;
        $previousBrief = $hasGeneratedBrief ? null : $site->website_brief;

        return Inertia::render('sites/settings', [
            'subscribed' => Billing::subscription($site) !== null,
            'site' => $site->only('id', 'name', 'website_brief') + [
                'website_details' => $site->website_details === null
                    ? null
                    : Arr::except($site->website_details, ['pages', 'public_name']),
            ],
            'previousDetails' => is_string($previousBrief) ? WebsiteBrief::import($previousBrief) : null,
            'kinds' => WebsiteBrief::KINDS,
            'tones' => WebsiteBrief::TONES,
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'website_details' => ['sometimes', 'array:kind,description,location,offerings,differentiators,goal,audience,tone,appearance'],
            'website_details.kind' => ['nullable', Rule::in(WebsiteBrief::KINDS)],
            'website_details.description' => ['nullable', 'string', 'min:20', 'max:4000'],
            'website_details.location' => ['nullable', 'string', 'max:200'],
            'website_details.offerings' => ['nullable', 'string', 'max:1200'],
            'website_details.differentiators' => ['nullable', 'string', 'max:800'],
            'website_details.goal' => ['nullable', 'string', 'max:400'],
            'website_details.audience' => ['nullable', 'string', 'max:300'],
            'website_details.tone' => ['nullable', Rule::in(WebsiteBrief::TONES)],
            'website_details.appearance' => ['nullable', 'string', 'max:600'],
        ], attributes: [
            'website_details.kind' => 'website type',
            'website_details.description' => 'website description',
            'website_details.appearance' => 'style notes',
        ]);

        DB::transaction(function () use ($site, $attributes): void {
            $current = Site::query()->lockForUpdate()->findOrFail($site->id);
            $savedDetails = $current->website_details ?? [];
            $details = $attributes['website_details'] ?? $savedDetails;
            $brief = WebsiteBrief::generate($details, $attributes['name']);
            if ($brief !== null || WebsiteBrief::generate($savedDetails, $current->name) !== null) {
                $attributes['website_brief'] = $brief;
            }

            $current->update($attributes);
        }, 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Website settings saved.']);

        return to_route('sites.settings', $site);
    }

    public function destroy(Site $site): RedirectResponse
    {
        Gate::authorize('delete', $site);
        try {
            Billing::cancel($site->user, [$site]);
        } catch (ApiErrorException $exception) {
            report($exception);
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Stripe could not cancel this website’s subscription, so it was not deleted. Try again.']);

            return back(fallback: route('sites.settings', $site));
        }
        $providerIds = CustomDomains::providerIds([(int) $site->getKey()]);
        if ($site->delete()) {
            SiteImageStorage::purge($site->user_id, $site->id);
            CustomDomains::release($providerIds);
        }

        return to_route('dashboard');
    }
}
