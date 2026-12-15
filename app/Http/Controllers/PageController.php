<?php

namespace App\Http\Controllers;

use App\Builder\DraftHistory;
use App\Models\Page;
use App\Models\PageRevision;
use App\Models\Site;
use App\Publishing\PublicAddress;
use App\Publishing\PublishingHost;
use App\Publishing\SiteSnapshot;
use App\Rules\PuckDocument;
use App\SiteDesign\PageTemplates;
use App\SiteDesign\SiteDesign;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PageController extends Controller
{
    private const PATH_IN_USE = 'This URL path is already in use. Check your archived pages too.';

    public function store(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $attributes = $this->metadata($request, $site);
        $input = $request->validate(['template' => ['nullable', 'string', Rule::in(array_keys(PageTemplates::TYPES))]]);
        $document = isset($input['template'])
            ? PageTemplates::document($input['template'], $site->name)
            : ['root' => [], 'content' => []];
        Validator::validate(['document' => $document], ['document' => [new PuckDocument($site)]]);

        try {
            $page = $site->pages()->create($attributes + [
                'content' => $document,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => self::PATH_IN_USE]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Page created.']);

        return to_route('pages.edit', [$site, $page]);
    }

    public function edit(Site $site, Page $page): Response
    {
        Gate::authorize('view', $page);
        $snapshot = $site->publications()->find($site->live_publication_id)?->snapshot;
        $index = $snapshot === null ? null : SiteSnapshot::pageIndex($snapshot, $page);
        $published = $index === null ? null : $snapshot['pages'][$index];
        $publicUrl = PublicAddress::for($site);
        $matchesPublication = false;
        if ($published !== null) {
            $draft = SiteSnapshot::page($page);
            $published['document'] = PuckDocument::forEditor($published['document']);
            $legacyDefaults = array_intersect_key($draft, array_flip(['id', 'draft_version']))
                + ['seo_title' => null, 'seo_description' => null];
            $matchesPublication = $draft == ($published + $legacyDefaults);
        }

        return Inertia::render('builder/edit', [
            'site' => $site->only('id', 'name'),
            'page' => $page->only('id', 'title', 'slug', 'draft_version'),
            'pages' => $site->pages()->oldest('id')->get(['id', 'title', 'slug', 'draft_version']),
            'publication' => [
                'domain' => PublishingHost::domain(),
                'subdomain' => $site->public_subdomain,
                'requiresSetup' => $snapshot === null,
                'version' => $site->publication_version,
                'publishedVersion' => $matchesPublication ? $page->draft_version : null,
                'url' => $published === null || $publicUrl === null
                    ? null
                    : $publicUrl.($published['slug'] === $snapshot['homepage'] ? '' : $published['slug']),
            ],
            'design' => SiteDesign::forDocument($site, $page->content, editing: true),
            'document' => PuckDocument::forEditor($page->content),
        ]);
    }

    public function preview(Site $site, Page $page): HttpResponse
    {
        Gate::authorize('view', $page);

        $response = Inertia::render('builder/preview', [
            'site' => $site->only('id', 'name'),
            'page' => $page->only('title'),
            'design' => SiteDesign::forDocument($site, $page->content),
            'document' => PuckDocument::forEditor($page->content),
        ])->toResponse(request());

        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    public function update(Request $request, Site $site, Page $page): RedirectResponse
    {
        Gate::authorize('update', $page);
        $attributes = $this->metadata($request, $site, $page);

        try {
            $page->update($attributes);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => self::PATH_IN_USE]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Page settings saved.']);

        return to_route('sites.show', $site);
    }

    public function saveDraft(Request $request, Site $site, Page $page): JsonResponse
    {
        Gate::authorize('update', $page);

        $attributes = $request->validate([
            'document' => ['required', new PuckDocument($site)],
            'version' => ['required', 'integer', 'min:1'],
            'autosave' => ['sometimes', 'boolean'],
        ]);

        $version = (int) $attributes['version'];
        $savedVersion = DB::transaction(function () use ($site, $page, $version, $attributes): ?int {
            $current = $site->pages()->whereKey($page->getKey())->lockForUpdate()->firstOrFail();
            if (($attributes['autosave'] ?? false)
                && ($current->draft_version === $version || $current->draft_version === $version + 1)
                && $current->content['content'] == $attributes['document']['content']) {
                return $current->draft_version;
            }
            if ($current->draft_version !== $version) {
                return null;
            }

            if ($attributes['autosave'] ?? false) {
                DraftHistory::autosave($current, $attributes['document']);
            } else {
                DraftHistory::replace($current, $attributes['document'], PageRevision::MANUAL);
            }

            return $current->draft_version;
        }, 3);

        if ($savedVersion === null) {
            return response()->json(['message' => 'This draft changed in another editor. Copy any unsaved work before reloading.'], 409);
        }

        return response()->json(['version' => $savedVersion]);
    }

    public function revisions(Site $site, Page $page): Response
    {
        Gate::authorize('view', $page);

        return Inertia::render('builder/revisions', [
            'site' => $site->only('id', 'name'),
            'page' => $page->only('id', 'title', 'slug', 'draft_version'),
            'revisions' => $page->revisions()->orderByDesc('version')
                ->paginate(15, ['id', 'version', 'source', 'created_at']),
        ]);
    }

    public function archive(Request $request, Site $site, Page $page): RedirectResponse
    {
        Gate::authorize('update', $page);
        $request->validate(['archived' => ['required', 'boolean']]);
        $archived = $request->boolean('archived');

        DB::transaction(function () use ($site, $page, $archived): void {
            $current = Site::query()->lockForUpdate()->findOrFail($site->id);
            $draft = $current->pages()->withTrashed()->lockForUpdate()->findOrFail($page->id);

            if ($archived) {
                $this->removeFromLive($current, $draft, 'archive');
                $draft->delete();
            } else {
                $draft->restore();
            }
        }, 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => $archived ? 'Page archived.' : 'Page restored.']);

        return back(fallback: route('sites.show', $site));
    }

    public function destroy(Site $site, Page $page): RedirectResponse
    {
        Gate::authorize('delete', $page);

        DB::transaction(function () use ($site, $page): void {
            $current = Site::query()->lockForUpdate()->findOrFail($site->id);
            $draft = $current->pages()->withTrashed()->lockForUpdate()->findOrFail($page->id);
            $this->removeFromLive($current, $draft, 'delete');
            $draft->forceDelete();
        }, 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Page deleted.']);

        return back(fallback: route('sites.show', $site));
    }

    /** Take a page off the public website. The caller holds a lock on the site. */
    private function removeFromLive(Site $site, Page $page, string $action): void
    {
        $snapshot = $site->publications()->find($site->live_publication_id)?->snapshot;
        $index = $snapshot === null ? null : SiteSnapshot::pageIndex($snapshot, $page);
        if ($index === null) {
            return;
        }

        if ($snapshot['pages'][$index]['slug'] === $snapshot['homepage']) {
            throw ValidationException::withMessages(['page' => "This is your live homepage. In Publishing, choose another homepage and publish all saved pages, or unpublish the website. Then {$action} this page."]);
        }

        $publication = $site->publications()->create([
            'snapshot' => SiteSnapshot::removePage($snapshot, $index),
        ]);
        $site->makeLive($publication->id);
    }

    /** @return array<string, mixed> */
    private function metadata(Request $request, Site $site, ?Page $page = null): array
    {
        $slug = Rule::unique('pages')->where('site_id', $site->getKey());
        if ($page !== null) {
            $slug->ignore($page);
        }

        return $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug],
            'seo_title' => ['sometimes', 'nullable', 'string', 'max:120'],
            'seo_description' => ['sometimes', 'nullable', 'string', 'max:320'],
        ], ['slug.unique' => self::PATH_IN_USE], ['slug' => 'page URL path']);
    }
}
