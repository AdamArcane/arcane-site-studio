<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\SitePublication;
use App\Publishing\PublishingHost;
use App\Publishing\SiteSnapshot;
use Illuminate\Database\UniqueConstraintViolationException;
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
        $pages = $site->pages()->oldest('id')->get(['id', 'title', 'slug', 'draft_version', 'seo_title', 'seo_description']);
        $live = $site->publications()->find($site->live_publication_id);

        return Inertia::render('sites/publishing', [
            'site' => $site->only('id', 'name', 'public_subdomain', 'publication_version', 'live_publication_id'),
            'pages' => $pages,
            'domain' => PublishingHost::domain(),
            'publicUrl' => $site->public_subdomain === null ? null : PublishingHost::url($site->public_subdomain),
            'source' => SiteSnapshot::fingerprint($site, $pages),
            'homepage' => $live->snapshot['homepage'] ?? null,
            'publications' => $site->publications()->latest('id')->paginate(12, ['id', 'created_at']),
        ]);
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

                $current->public_subdomain = $subdomain;
                $this->makeLive($current, $publication->id);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['subdomain' => 'That subdomain is already in use.']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Website published.']);

        return to_route('publications.index', $site);
    }

    public function destroy(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $input = $request->validate(['version' => ['required', 'integer', 'min:0']]);

        DB::transaction(function () use ($site, $input): void {
            $current = $this->lockCurrent($site, (int) $input['version']);
            $this->makeLive($current, null);
        }, 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Website unpublished.']);

        return to_route('publications.index', $site);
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
            $this->makeLive($current, $publication->id);
        }, 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Publication restored.']);

        return to_route('publications.index', $site);
    }

    private function lockCurrent(Site $site, int $version): Site
    {
        $current = Site::query()->lockForUpdate()->findOrFail($site->id);
        if ($current->publication_version !== $version) {
            throw ValidationException::withMessages(['version' => 'Publishing status changed. Review the current status and try again.']);
        }

        return $current;
    }

    private function makeLive(Site $site, ?int $publicationId): void
    {
        $site->live_publication_id = $publicationId;
        $site->publication_version++;
        $site->save();
    }
}
