<?php

namespace App\Http\Controllers;

use App\Billing\AccountPlan;
use App\Billing\AiAllowance;
use App\Billing\Billing;
use App\Models\Page;
use App\Models\Site;
use App\Models\User;
use App\Publishing\CustomDomains;
use App\Publishing\PageReadiness;
use App\Publishing\PublicAddress;
use App\Publishing\PublishingHost;
use App\Publishing\SiteSnapshot;
use App\SiteDesign\GuidedSetup;
use App\SiteDesign\PageTemplates;
use App\SiteDesign\SiteDesign;
use App\SiteDesign\SiteImageStorage;
use App\SiteDesign\StockImages;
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

class SiteController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $free = Billing::websitesBlockingAnother($user);
        $archived = $request->boolean('archived');

        $sites = $user->sites()
            ->select(['id', 'name', 'suspended_at', 'archived_at'])
            ->when($archived, fn (Builder $query) => $query->whereNotNull('archived_at'), fn (Builder $query) => $query->whereNull('archived_at'))
            ->withCount('pages')
            ->latest('id')
            ->paginate(24)->withQueryString();
        // Deleting cancels a Plus subscription, which the confirmation says.
        $sites->through(fn (Site $site) => [
            ...$site->only('id', 'name', 'suspended_at', 'pages_count'),
            'archived' => $site->archived_at !== null,
            'subscribed' => Billing::subscription($site->setRelation('user', $user)) !== null,
        ]);

        return Inertia::render('dashboard', [
            'upgradeToAdd' => $free->isEmpty() ? null : ['name' => $free->first()->name, 'count' => $free->count()],
            'accountPlan' => AccountPlan::enabled() ? [
                'name' => AccountPlan::for($user),
                'limit' => AccountPlan::siteLimit($user),
                'used' => AccountPlan::activeSites($user),
                'deadline' => $user->site_limit_deadline?->toIso8601String(),
            ] : null,
            'archived' => $archived,
            'archivedCount' => $user->sites()->whereNotNull('archived_at')->count(),
            'sites' => $sites,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:120']]);

        $site = DB::transaction(function () use ($request, $input): Site {
            // Locked so two requests at once cannot both pass the check.
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            if (Billing::websitesBlockingAnother($user)->isNotEmpty()) {
                throw ValidationException::withMessages(['name' => AccountPlan::enabled()
                    ? 'Your account has reached its website limit. Archive a website or change your plan.'
                    : 'Upgrade your Free website to Plus before adding another.']);
            }

            $site = $user->sites()->create(['name' => $input['name']]);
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
                            'body' => PageTemplates::STARTER_BODY,
                        ],
                    ]],
                ],
            ]);

            return $site;
        }, 3);

        return to_route('site-setup.show', $site);
    }

    public function show(Request $request, Site $site): Response|RedirectResponse
    {
        Gate::authorize('view', $site);

        $snapshot = $site->publications()->find($site->live_publication_id)?->snapshot;
        $homepageId = SiteSnapshot::preferredHomepageId($site, $snapshot)
            ?? $site->pages()->where('slug', 'home')->first(['id'])->id
            ?? $site->pages()->oldest('id')->first(['id'])?->id;
        $domain = PublishingHost::domain();
        $archived = $request->boolean('archived');
        $pages = $site->pages()->when($archived, fn (Builder $query) => $query->onlyTrashed())
            ->select(['id', 'title', 'slug', 'draft_version', 'seo_title', 'seo_description', 'show_in_header', 'show_in_footer'])
            ->oldest('id')->paginate(24)->withQueryString();

        // Removing the last entry on a later page must not leave an empty screen.
        if ($pages->isEmpty() && $pages->currentPage() > 1) {
            return redirect($pages->url($pages->lastPage()));
        }

        // Publishing releases every saved page, so the status looks past this list.
        $allPages = $domain === null ? null : $site->pages()->oldest('id')
            ->get(['id', 'title', 'slug', 'draft_version', 'seo_title', 'seo_description', 'show_in_header', 'show_in_footer', 'content']);

        return Inertia::render('sites/show', [
            'publishStatus' => $allPages === null || $allPages->isEmpty() ? null : [
                'live' => $snapshot !== null,
                'suspended' => $site->isSuspended(),
                'url' => PublicAddress::for($site),
                'source' => SiteSnapshot::fingerprint($site, $allPages),
                'changes' => $snapshot === null ? [] : SiteSnapshot::changes($site, $snapshot, $allPages, $homepageId),
                'checks' => PageReadiness::forPages($site, $allPages),
                'pages' => $allPages->map->only('id', 'title'),
            ],
            'archived' => $archived,
            'canSetUp' => ! $archived && GuidedSetup::available($site),
            'pageTemplates' => collect(PageTemplates::TYPES)->map(fn (array $type, string $id) => ['id' => $id] + $type)->values(),
            'generation' => [
                'available' => filled(config('services.openai.key')),
                'hasBrief' => filled($site->website_brief),
                'suspended' => $site->isSuspended(),
                'allowance' => AiAllowance::for($site, AiAllowance::GENERATION),
                'requestKey' => (string) Str::uuid(),
                'stockPhotos' => StockImages::enabled(),
            ],
            'site' => $site->only('id', 'name'),
            'menus' => SiteDesign::menus($site),
            'publication' => [
                'domain' => $domain,
                'subdomain' => $site->public_subdomain,
                'homepageId' => $homepageId,
                'preferredHomepageId' => $site->homepage_page_id,
                'requiresSetup' => $snapshot === null,
                'version' => $site->publication_version,
                'pages' => $snapshot === null && $domain !== null
                    ? $site->pages()->oldest('id')->get(['id', 'title', 'slug', 'draft_version'])
                    : [],
            ],
            'pages' => $pages->through(function (Page $page) use ($snapshot): array {
                $index = $snapshot === null ? null : SiteSnapshot::pageIndex($snapshot, $page);

                return $page->only('id', 'title', 'slug', 'draft_version', 'seo_title', 'seo_description', 'show_in_header', 'show_in_footer') + [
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

    /** Takes a website offline and out of the Free limit, or brings it back. */
    public function archive(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $archive = (bool) $request->validate(['archived' => ['required', 'boolean']])['archived'];

        $error = DB::transaction(function () use ($site, $archive): ?string {
            // Locked so restoring two websites at once cannot both pass the check.
            $user = User::query()->lockForUpdate()->findOrFail($site->user_id);
            $site = $user->sites()->lockForUpdate()->findOrFail($site->id);
            if (($site->archived_at !== null) === $archive) {
                return null;
            }

            if (! $archive) {
                $site->setRelation('user', $user);
                if (AccountPlan::enabled() && Billing::websitesBlockingAnother($user)->isNotEmpty()) {
                    return 'Your account has reached its website limit. Archive an active website before restoring this one.';
                }
                if (! AccountPlan::enabled() && ! $site->hasPlus() && Billing::websitesBlockingAnother($user)->isNotEmpty()) {
                    return 'Upgrade your other Free website to Plus, or delete or archive it, before restoring this one.';
                }
            }

            $site->forceFill(['archived_at' => $archive ? now() : null])->save();

            return null;
        });

        if ($error !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $error]);

            return back(fallback: route('dashboard', ['archived' => 1]));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $archive
            ? "“{$site->name}” is archived and offline. Restore it any time."
            : "“{$site->name}” is restored. Its last published version is live again."]);

        return to_route('dashboard', $archive ? [] : ['archived' => 0]);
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
