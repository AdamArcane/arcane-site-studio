<?php

namespace App\Http\Controllers;

use App\Builder\DraftHistory;
use App\Models\Page;
use App\Models\PageRevision;
use App\Models\Site;
use App\Rules\PuckDocument;
use App\SiteDesign\SiteDesign;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class PageController extends Controller
{
    private const PATH_IN_USE = 'This URL path is already in use.';

    public function store(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $attributes = $this->metadata($request, $site);

        try {
            $page = $site->pages()->create($attributes + [
                'content' => ['root' => (object) [], 'content' => []],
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

        return Inertia::render('builder/edit', [
            'site' => $site->only('id', 'name'),
            'page' => $page->only('id', 'title', 'slug', 'draft_version'),
            'pages' => $site->pages()->oldest('id')->get(['id', 'title', 'slug']),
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
        ]);

        $version = (int) $attributes['version'];
        $updated = DB::transaction(function () use ($site, $page, $version, $attributes): bool {
            $current = $site->pages()->whereKey($page->getKey())->lockForUpdate()->firstOrFail();
            if ($current->draft_version !== $version) {
                return false;
            }

            DraftHistory::replace($current, $attributes['document'], PageRevision::MANUAL);

            return true;
        }, 3);

        if (! $updated) {
            return response()->json(['message' => 'This draft changed in another editor. Copy any unsaved work before reloading.'], 409);
        }

        return response()->json(['version' => $version + 1]);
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

    public function destroy(Site $site, Page $page): RedirectResponse
    {
        Gate::authorize('delete', $page);
        $page->delete();

        return to_route('sites.show', $site);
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
