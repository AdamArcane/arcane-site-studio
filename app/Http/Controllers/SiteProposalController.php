<?php

namespace App\Http\Controllers;

use App\Builder\DraftHistory;
use App\Jobs\GenerateSiteProposal;
use App\Models\PageRevision;
use App\Models\Site;
use App\Models\SiteProposal;
use App\Rules\PuckDocument;
use App\SiteDesign\SiteDesign;
use Illuminate\Database\UniqueConstraintViolationException;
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

class SiteProposalController extends Controller
{
    public function index(Site $site): Response
    {
        Gate::authorize('view', $site);

        return Inertia::render('proposals/index', [
            'site' => $site->only('id', 'name'),
            'generationAvailable' => filled(config('services.openai.key')),
            'requestKey' => (string) Str::uuid(),
            'proposals' => $site->proposals()->latest('id')->paginate(15, ['id', 'status', 'created_at']),
        ]);
    }

    public function store(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $input = $request->validate([
            'brief' => ['required', 'string', 'min:20', 'max:4000'],
            'request_key' => ['required', 'uuid'],
        ]);

        $proposal = DB::transaction(function () use ($site, $input): SiteProposal {
            Site::query()->lockForUpdate()->findOrFail($site->getKey());

            $existing = $site->proposals()->where('idempotency_key', $input['request_key'])->first();
            if ($existing !== null) {
                return $existing;
            }

            if (blank(config('services.openai.key'))) {
                throw ValidationException::withMessages(['brief' => 'AI generation is unavailable until an OpenAI API key is configured.']);
            }

            $source = $site->pages()->get(['id', 'slug', 'title', 'draft_version'])
                ->mapWithKeys(fn ($page) => [$page->slug => [
                    'id' => (int) $page->getKey(),
                    'title' => $page->title,
                    'version' => $page->draft_version,
                ]])->all();

            $proposal = $site->proposals()->create([
                'idempotency_key' => $input['request_key'],
                'brief' => $input['brief'],
                'status' => SiteProposal::QUEUED,
                'source_pages' => $source,
            ]);

            DB::afterCommit(function () use ($proposal): void {
                try {
                    Bus::dispatch(new GenerateSiteProposal($proposal->id));
                } catch (Throwable) {
                    $proposal->update(['status' => SiteProposal::FAILED]);
                }
            });

            return $proposal;
        }, 3);

        return to_route('proposals.show', [$site, $proposal]);
    }

    public function brief(Request $request, Site $site): JsonResponse
    {
        Gate::authorize('update', $site);
        $data = $request->validate([
            'kind' => ['required', 'in:Business,Personal,Other'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['required', 'string', 'min:20', 'max:1000'],
            'goal' => ['nullable', 'string', 'max:400'],
            'audience' => ['nullable', 'string', 'max:300'],
            'pages' => ['nullable', 'string', 'max:400'],
            'tone' => ['nullable', 'in:Friendly,Professional,Creative,Warm and conversational,Clear and direct'],
            'appearance' => ['nullable', 'string', 'max:600'],
        ]);

        $labels = ['kind' => 'Website type', 'name' => 'Name', 'description' => 'About', 'goal' => 'Goal', 'audience' => 'Audience', 'pages' => 'Requested pages', 'tone' => 'Tone', 'appearance' => 'Style and additional notes'];
        $lines = [];
        foreach ($labels as $key => $label) {
            $value = trim($data[$key] ?? '');
            if ($value !== '') {
                $lines[] = $label.': '.$value;
            }
        }

        return response()->json(['brief' => implode("\n", $lines)]);
    }

    public function show(Site $site, SiteProposal $proposal): Response
    {
        Gate::authorize('view', $site);

        return Inertia::render('proposals/show', [
            'site' => $site->only('id', 'name'),
            'proposal' => $proposal->only('id', 'brief', 'status', 'version'),
            'pages' => array_map(fn (array $page) => [
                'title' => $page['title'],
                'slug' => $page['slug'],
                'replaces' => $proposal->source_pages[$page['slug']]['title'] ?? null,
            ], $proposal->pages ?? []),
        ]);
    }

    public function edit(Site $site, SiteProposal $proposal, int $index): Response
    {
        Gate::authorize('view', $site);
        abort_unless($proposal->status === SiteProposal::READY && isset($proposal->pages[$index]), 404);
        $page = $proposal->pages[$index];

        return Inertia::render('builder/proposal-edit', [
            'site' => $site->only('id', 'name'),
            'proposal' => $proposal->only('id', 'version'),
            'page' => ['index' => $index, 'title' => $page['title']],
            'pages' => array_map(fn (array $item) => [
                'title' => $item['title'],
                'slug' => $item['slug'],
            ], $proposal->pages),
            'design' => SiteDesign::forDocument($site, $page['document'], editing: true),
            'document' => PuckDocument::forEditor($page['document']),
        ]);
    }

    public function saveDraft(Request $request, Site $site, SiteProposal $proposal, int $index): JsonResponse
    {
        Gate::authorize('update', $site);
        abort_unless(isset($proposal->pages[$index]), 404);

        $input = $request->validate([
            'document' => ['required', new PuckDocument($site)],
            'version' => ['required', 'integer', 'min:1'],
        ]);

        $version = (int) $input['version'];
        $pages = $proposal->pages;
        $pages[$index]['document'] = PuckDocument::forEditor($input['document']);

        $updated = $proposal->version === $version && $site->proposals()->whereKey($proposal->getKey())
            ->where('status', SiteProposal::READY)
            ->where('version', $version)
            ->update(['pages' => json_encode($pages, JSON_THROW_ON_ERROR), 'version' => $version + 1]);

        if (! $updated) {
            return response()->json(['message' => 'This proposal changed in another tab. Copy any unsaved work before reloading.'], 409);
        }

        return response()->json(['version' => $version + 1]);
    }

    public function apply(Request $request, Site $site, SiteProposal $proposal): RedirectResponse
    {
        Gate::authorize('update', $site);
        $input = $request->validate(['version' => ['required', 'integer', 'min:1']]);

        try {
            DB::transaction(function () use ($site, $proposal, $input): void {
                Site::query()->lockForUpdate()->findOrFail($site->getKey());
                $current = $site->proposals()->whereKey($proposal->getKey())->lockForUpdate()->firstOrFail();
                if ($current->status === SiteProposal::APPLIED) {
                    return;
                }

                $pages = $current->pages;
                if ($current->status !== SiteProposal::READY || $pages === null || $current->version !== (int) $input['version']) {
                    throw ValidationException::withMessages(['version' => 'This proposal changed. Review the current proposal before applying it.']);
                }

                $targets = $site->pages()->whereIn('slug', array_column($pages, 'slug'))
                    ->lockForUpdate()->get()->keyBy('slug');

                foreach ($pages as $page) {
                    $target = $targets->get($page['slug']);
                    $source = $current->source_pages[$page['slug']] ?? null;
                    $match = $target === null ? null : [
                        'id' => (int) $target->getKey(),
                        'title' => $target->title,
                        'version' => $target->draft_version,
                    ];

                    $expected = $source === null ? null : [
                        'id' => $source['id'],
                        'title' => $source['title'],
                        'version' => $source['version'],
                    ];

                    if ($match !== $expected) {
                        throw ValidationException::withMessages(['version' => "The /{$page['slug']} draft changed after you requested this proposal. Generate a new proposal before applying changes."]);
                    }

                    if ($target === null) {
                        $site->pages()->create([
                            'title' => $page['title'],
                            'slug' => $page['slug'],
                            'content' => PuckDocument::forEditor($page['document']),
                        ]);
                    } else {
                        $target->title = $page['title'];
                        DraftHistory::replace($target, $page['document'], PageRevision::SITE_PROPOSAL);
                    }
                }

                $current->update(['status' => SiteProposal::APPLIED]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['version' => 'A proposed page slug is now in use. Generate a new proposal before applying changes.']);
        }

        return to_route('proposals.show', [$site, $proposal]);
    }
}
