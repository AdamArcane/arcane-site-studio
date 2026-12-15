<?php

namespace App\Http\Controllers;

use App\Billing\AiAllowance;
use App\Builder\DraftHistory;
use App\Jobs\GeneratePageEdit;
use App\Models\Page;
use App\Models\PageEditProposal;
use App\Models\PageRevision;
use App\Models\Site;
use App\Rules\PuckDocument;
use App\SiteDesign\SiteDesign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PageEditController extends Controller
{
    public function index(Request $request, Site $site, Page $page): Response|JsonResponse
    {
        Gate::authorize('view', $page);

        $settings = [
            'generationAvailable' => filled(config('services.openai.key')),
            'requestKey' => (string) Str::uuid(),
            'allowance' => AiAllowance::for($site, AiAllowance::EDIT),
        ];
        $proposals = $page->editProposals()->latest('id');
        $columns = ['id', 'instruction', 'status', 'source_version'];

        if ($request->expectsJson()) {
            return response()->json($settings + [
                'proposals' => $proposals->limit(5)->get($columns),
            ], headers: ['Cache-Control' => 'private, no-store']);
        }

        return Inertia::render('page-edits/index', $this->context($site, $page) + $settings + [
            'proposals' => $proposals->paginate(10, $columns, 'proposals')->withQueryString(),
            'revisions' => $page->revisions()->orderByDesc('version')
                ->paginate(10, ['id', 'version'], 'revisions')->withQueryString(),
        ]);
    }

    public function store(Request $request, Site $site, Page $page): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $page);
        $input = $request->validate([
            'instruction' => ['required', 'string', 'max:4000'],
            'request_key' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $proposal = DB::transaction(function () use ($site, $page, $input): PageEditProposal {
            $current = $site->pages()->whereKey($page->getKey())->lockForUpdate()->firstOrFail();
            $existing = $current->editProposals()->where('request_key', $input['request_key'])->first();

            if ($existing !== null) {
                return $existing;
            }

            if ($site->isSuspended()) {
                throw ValidationException::withMessages(['instruction' => 'This website is suspended, so AI editing is unavailable.']);
            }

            if (blank(config('services.openai.key'))) {
                throw ValidationException::withMessages(['instruction' => 'AI editing is unavailable until an OpenAI API key is configured.']);
            }

            if ($current->draft_version !== (int) $input['version']) {
                throw ValidationException::withMessages(['version' => 'The saved draft changed. Review the current draft before requesting an edit.']);
            }

            AiAllowance::reserve($site, AiAllowance::EDIT, $input['request_key'], 'instruction');

            $proposal = $current->editProposals()->create([
                'request_key' => $input['request_key'],
                'instruction' => $input['instruction'],
                'status' => PageEditProposal::QUEUED,
                'source_version' => $current->draft_version,
                'source_document' => PuckDocument::forEditor($current->content),
            ]);

            DB::afterCommit(function () use ($proposal, $site): void {
                try {
                    Bus::dispatch(new GeneratePageEdit($proposal->id));
                } catch (Throwable) {
                    $proposal->update(['status' => PageEditProposal::FAILED]);
                    AiAllowance::release((int) $site->getKey(), AiAllowance::EDIT, $proposal->request_key);
                }
            });

            return $proposal;
        }, 3);

        if ($request->expectsJson()) {
            return response()->json([
                'proposal' => $proposal->only('id', 'instruction', 'status', 'source_version'),
                'requestKey' => (string) Str::uuid(),
            ]);
        }

        return to_route('page-edits.show', [$site, $page, $proposal]);
    }

    public function show(Site $site, Page $page, PageEditProposal $editProposal): Response
    {
        Gate::authorize('view', $page);

        return Inertia::render('page-edits/show', $this->context($site, $page) + [
            'proposal' => $editProposal->only('id', 'instruction', 'status', 'source_version', 'version'),
        ]);
    }

    public function edit(Site $site, Page $page, PageEditProposal $editProposal): Response
    {
        Gate::authorize('view', $page);
        abort_unless($editProposal->status === PageEditProposal::READY && $editProposal->document !== null, 404);

        return Inertia::render('builder/page-edit-proposal', $this->context($site, $page) + [
            'proposal' => $editProposal->only('id', 'version'),
            'design' => SiteDesign::forDocument($site, $editProposal->document, editing: true),
            'document' => PuckDocument::forEditor($editProposal->document),
        ]);
    }

    public function saveDraft(Request $request, Site $site, Page $page, PageEditProposal $editProposal): JsonResponse
    {
        Gate::authorize('update', $page);
        $input = $request->validate([
            'document' => ['required', new PuckDocument($site)],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $version = (int) $input['version'];
        $updated = $page->editProposals()->whereKey($editProposal->getKey())
            ->where('status', PageEditProposal::READY)
            ->where('version', $version)
            ->update([
                'document' => json_encode(PuckDocument::forEditor($input['document']), JSON_THROW_ON_ERROR),
                'version' => $version + 1,
            ]);

        if ($updated === 0) {
            return response()->json(['message' => 'This proposal changed in another tab. Copy any unsaved work before reloading.'], 409);
        }

        return response()->json(['version' => $version + 1]);
    }

    public function apply(Request $request, Site $site, Page $page, PageEditProposal $editProposal): RedirectResponse
    {
        Gate::authorize('update', $page);
        $input = $request->validate(['version' => ['required', 'integer', 'min:1']]);

        DB::transaction(function () use ($site, $page, $editProposal, $input): void {
            $current = $site->pages()->whereKey($page->getKey())->lockForUpdate()->firstOrFail();
            $proposal = $current->editProposals()->whereKey($editProposal->getKey())->lockForUpdate()->firstOrFail();
            if ($proposal->status === PageEditProposal::APPLIED) {
                return;
            }

            if ($proposal->status !== PageEditProposal::READY || $proposal->document === null || $proposal->version !== (int) $input['version']) {
                throw ValidationException::withMessages(['version' => 'This proposal changed. Review the current proposal before applying it.']);
            }

            if ($current->draft_version !== $proposal->source_version) {
                throw ValidationException::withMessages(['version' => 'The saved draft changed after this request. Request a new edit from the current draft.']);
            }

            DraftHistory::replace($current, $proposal->document, PageRevision::PAGE_EDIT);
            $proposal->update(['status' => PageEditProposal::APPLIED]);
        }, 3);

        return to_route('page-edits.show', [$site, $page, $editProposal]);
    }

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
