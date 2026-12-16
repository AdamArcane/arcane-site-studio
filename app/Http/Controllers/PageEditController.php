<?php

namespace App\Http\Controllers;

use App\Builder\DraftHistory;
use App\Models\Page;
use App\Models\PageRevision;
use App\Models\Site;
use App\Rules\PuckDocument;
use App\SiteDesign\SiteDesign;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PageEditController extends Controller
{
    public function revision(Site $site, Page $page, PageRevision $revision): Response
    {
        Gate::authorize('view', $page);

        return Inertia::render('page-edits/revision', $this->context($site, $page) + [
            'revision' => $revision->only('id', 'version', 'source', 'created_at'),
            'design' => SiteDesign::forDocument($site, $revision->document),
            'document' => PuckDocument::forEditor($revision->document),
            'current' => [
                'design' => SiteDesign::forDocument($site, $page->content),
                'document' => PuckDocument::forEditor($page->content),
            ],
        ]);
    }

    public function restore(Request $request, Site $site, Page $page, PageRevision $revision): RedirectResponse
    {
        Gate::authorize('update', $page);
        $input = $request->validate(['version' => ['required', 'integer', 'min:1']]);

        DB::transaction(function () use ($site, $page, $revision, $input): void {
            $current = $site->pages()->whereKey($page->getKey())->lockForUpdate()->firstOrFail();
            if ($current->draft_version !== (int) $input['version']) {
                throw ValidationException::withMessages(['version' => 'The saved draft changed. Review the current draft before restoring this revision.']);
            }

            DraftHistory::replace($current, $revision->document, PageRevision::RESTORE);
        }, 3);

        return to_route('pages.edit', [$site, $page]);
    }

    /** @return array<string, mixed> */
    private function context(Site $site, Page $page): array
    {
        return [
            'site' => $site->only('id', 'name'),
            'page' => $page->only('id', 'title', 'slug', 'draft_version'),
        ];
    }
}
