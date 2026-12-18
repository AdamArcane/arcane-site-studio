<?php

namespace App\Http\Controllers;

use App\Billing\Billing;
use App\Models\Page;
use App\Models\Site;
use App\Models\SitePublication;
use App\Publishing\CustomDomains;
use App\Publishing\PageReadiness;
use App\Publishing\PublicAddress;
use App\Publishing\PublishingHost;
use App\Publishing\SiteSnapshot;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SitePublicationController extends Controller
{
    public function index(Site $site): Response
    {
        Gate::authorize('view', $site);
        $pages = $site->pages()->oldest('id')->get(['id', 'title', 'slug', 'draft_version', 'seo_title', 'seo_description', 'show_in_header', 'show_in_footer', 'content']);
        $live = $site->publications()->find($site->live_publication_id);

        return Inertia::render('sites/publishing', [
            'site' => $site->only('id', 'name', 'public_subdomain', 'publication_version', 'live_publication_id', 'suspended_at'),
            'pages' => $pages->map->only('id', 'title', 'slug', 'draft_version', 'seo_title', 'seo_description', 'show_in_header', 'show_in_footer'),
            'checks' => PageReadiness::forPages($site, $pages),
            'domain' => PublishingHost::domain(),
            'publicUrl' => PublicAddress::for($site),
            'customDomain' => $this->customDomain($site),
            'source' => SiteSnapshot::fingerprint($site, $pages),
            'settingsSource' => SiteSnapshot::settingsFingerprint($site),
            'homepageId' => SiteSnapshot::preferredHomepageId($site, $live?->snapshot),
            'publications' => $site->publications()->latest('id')->paginate(12, ['id', 'created_at']),
        ]);
    }

    /** @return array<string, mixed>|null */
    private function customDomain(Site $site): ?array
    {
        $domain = $site->domain;
        if (! CustomDomains::enabled()) {
            return null;
        }
        $allowed = $site->customDomainsAllowed();
        $upgrade = Billing::offersUpgrade($site);
        if (! $allowed && ! $upgrade && $domain === null) {
            return null;
        }

        return [
            'allowed' => $allowed,
            'upgrade' => $upgrade,
            'target' => CustomDomains::target(),
            'domain' => $domain === null ? null : [
                'hostname' => $domain->hostname,
                'status' => $domain->status,
                'problem' => $domain->problem,
                'txtName' => CustomDomains::TXT_LABEL.'.'.$domain->hostname,
                'txtValue' => $domain->token,
            ],
        ];
    }

    public function store(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $input = $request->validate([
            'subdomain' => ['nullable', 'string', 'regex:/^'.PublishingHost::LABEL.'$/D'],
            'homepage' => ['required', 'integer', 'min:1'],
            'source' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'version' => ['required', 'integer', 'min:0'],
        ]);

        if (PublishingHost::domain() === null) {
            throw ValidationException::withMessages(['publication' => 'Hosted publishing is unavailable.']);
        }

        try {
            DB::transaction(function () use ($site, $input): void {
                $current = $this->lockCurrent($site, (int) $input['version']);
                $subdomain = $current->public_subdomain ?? $input['subdomain'] ?? null;
                if ($subdomain === null) {
                    throw ValidationException::withMessages(['subdomain' => 'Choose a subdomain for this website.']);
                }
                if (PublishingHost::url($subdomain) === null) {
                    throw ValidationException::withMessages(['subdomain' => 'That subdomain is reserved. Choose another subdomain.']);
                }

                $pages = $current->pages()->oldest('id')->lockForUpdate()->get();
                if (! hash_equals(SiteSnapshot::fingerprint($current, $pages), $input['source'])) {
                    throw ValidationException::withMessages(['source' => 'The saved website changed. Review the updated pages before publishing.']);
                }

                $publication = $current->publications()->create([
                    'snapshot' => SiteSnapshot::capture($current, $pages, (int) $input['homepage']),
                ]);

                $current->homepage_page_id = (int) $input['homepage'];
                $current->public_subdomain = $subdomain;
                $current->makeLive($publication->id);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['subdomain' => 'That subdomain is already in use.']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Website published.']);

        return back(fallback: route('publications.index', $site));
    }

    public function destroy(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $input = $request->validate(['version' => ['required', 'integer', 'min:0']]);

        DB::transaction(function () use ($site, $input): void {
            $current = $this->lockCurrent($site, (int) $input['version'], publishing: false);
            $current->makeLive(null);
        }, 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Website unpublished.']);

        return to_route('publications.index', $site);
    }

    public function publishPage(Request $request, Site $site, Page $page): JsonResponse|RedirectResponse
    {
        Gate::authorize('update', $page);
        $input = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'draft_version' => ['required', 'integer', 'min:1'],
            'subdomain' => ['nullable', 'string', 'regex:/^'.PublishingHost::LABEL.'$/D'],
            'homepage' => ['nullable', 'integer', 'min:1'],
            'homepage_version' => ['nullable', 'integer', 'min:1'],
            'make_homepage' => ['sometimes', 'boolean'],
        ]);

        if (PublishingHost::domain() === null) {
            throw ValidationException::withMessages(['publication' => 'A hosting domain must be configured to publish.']);
        }

        try {
            $result = DB::transaction(function () use ($site, $page, $input): array {
                $current = $this->lockCurrent($site, (int) $input['version']);
                $draft = $current->pages()->lockForUpdate()->findOrFail($page->id);
                if ($draft->draft_version !== (int) $input['draft_version']) {
                    throw ValidationException::withMessages(['draft_version' => 'The saved draft changed. Reload before publishing.']);
                }

                $subdomain = $current->public_subdomain ?? $input['subdomain'] ?? null;
                if ($subdomain === null) {
                    throw ValidationException::withMessages(['subdomain' => 'Choose a subdomain for this website.']);
                }
                $url = PublishingHost::url($subdomain);
                if ($url === null) {
                    throw ValidationException::withMessages(['subdomain' => 'That subdomain is reserved. Choose another subdomain.']);
                }

                if ($current->live_publication_id === null) {
                    $homepageId = (int) ($input['homepage'] ?? 0);
                    $pages = $current->pages()->whereKey(array_unique([$draft->id, $homepageId]))
                        ->oldest('id')->lockForUpdate()->get();
                    $homepage = $pages->find($homepageId);
                    if ($homepage === null) {
                        throw ValidationException::withMessages(['homepage' => 'Choose a page on this website as the homepage.']);
                    }
                    if ($homepageId !== $draft->id && $homepage->draft_version !== (int) ($input['homepage_version'] ?? 0)) {
                        throw ValidationException::withMessages(['homepage' => 'The homepage draft changed. Reload before publishing it.']);
                    }
                    $snapshot = SiteSnapshot::capture($current, $pages, $homepageId);
                    $current->homepage_page_id = $homepageId;
                } else {
                    $live = $current->publications()->findOrFail($current->live_publication_id);
                    $snapshot = SiteSnapshot::replacePage($current, $live->snapshot, $draft);
                    if ($input['make_homepage'] ?? false) {
                        if ($current->homepage_page_id !== $draft->id) {
                            throw ValidationException::withMessages(['homepage' => 'The homepage choice changed. Reload before publishing.']);
                        }
                        $snapshot['homepage'] = $draft->slug;
                    }
                }

                $publication = $current->publications()->create(['snapshot' => $snapshot]);
                $current->public_subdomain = $subdomain;
                $current->makeLive($publication->id);

                return [
                    'version' => $current->publication_version,
                    'draft_version' => $draft->draft_version,
                    'url' => $url.($snapshot['homepage'] === $draft->slug ? '' : $draft->slug),
                ];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['subdomain' => 'That subdomain is already in use.']);
        }

        if ($request->expectsJson()) {
            return response()->json($result);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Page published.']);

        return back(fallback: route('sites.show', $site));
    }

    public function restore(Request $request, Site $site, SitePublication $publication): RedirectResponse
    {
        Gate::authorize('update', $site);
        $input = $request->validate(['version' => ['required', 'integer', 'min:0']]);

        if (PublishingHost::domain() === null) {
            throw ValidationException::withMessages(['publication' => 'Hosted publishing is unavailable.']);
        }

        DB::transaction(function () use ($site, $publication, $input): void {
            $current = $this->lockCurrent($site, (int) $input['version']);
            $images = array_keys($publication->snapshot['images'] ?? []);
            if ($current->images()->whereKey($images)->count() !== count($images)) {
                throw ValidationException::withMessages(['publication' => 'That publication uses an image that has been deleted, so it cannot be restored.']);
            }

            $current->makeLive($publication->id);
        }, 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Publication restored.']);

        return to_route('publications.index', $site);
    }

    public function publishSettings(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $input = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'source' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
        ]);

        DB::transaction(function () use ($site, $input): void {
            $current = $this->lockCurrent($site, (int) $input['version']);
            if ($current->live_publication_id === null || PublishingHost::domain() === null) {
                throw ValidationException::withMessages(['publication' => 'Publish a page before updating the live site settings.']);
            }
            if (! hash_equals(SiteSnapshot::settingsFingerprint($current), $input['source'])) {
                throw ValidationException::withMessages(['source' => 'The saved site settings changed. Review the current settings before publishing.']);
            }

            $live = $current->publications()->findOrFail($current->live_publication_id);
            $publication = $current->publications()->create([
                'snapshot' => SiteSnapshot::replaceSettings($current, $live->snapshot),
            ]);
            $current->makeLive($publication->id);
        }, 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Site settings published.']);

        return to_route('publications.index', $site);
    }

    /** A suspended website can be taken offline, but nothing new can go live. */
    private function lockCurrent(Site $site, int $version, bool $publishing = true): Site
    {
        $current = Site::query()->lockForUpdate()->findOrFail($site->id);
        if ($publishing && $current->isSuspended()) {
            throw ValidationException::withMessages(['publication' => 'This website is suspended and cannot be published.']);
        }
        if ($current->publication_version !== $version) {
            throw ValidationException::withMessages(['version' => 'Publishing status changed. Review the current status and try again.']);
        }

        return $current;
    }
}
