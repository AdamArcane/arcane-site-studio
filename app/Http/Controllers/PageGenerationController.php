<?php

namespace App\Http\Controllers;

use App\Billing\AiAllowance;
use App\Jobs\GeneratePage;
use App\Models\PageGeneration;
use App\Models\Site;
use App\SiteGeneration\WebsiteBrief;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class PageGenerationController extends Controller
{
    public function store(Request $request, Site $site): RedirectResponse
    {
        Gate::authorize('update', $site);
        $input = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'slug' => [
                'required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
                // Archived pages keep their path, so the check includes them.
                Rule::unique('pages')->where('site_id', $site->getKey()),
            ],
            'instruction' => ['nullable', 'string', 'max:1000'],
            'request_key' => ['required', 'uuid'],
            // Asked for in place when the website has no saved details yet.
            'description' => ['nullable', 'string', 'min:20', 'max:4000'],
        ], ['slug.unique' => 'This URL path is already in use. Check your archived pages too.'], ['slug' => 'page URL path']);

        $generation = DB::transaction(function () use ($site, $input): PageGeneration {
            $current = Site::query()->lockForUpdate()->findOrFail($site->id);

            $existing = $site->pageGenerations()->where('idempotency_key', $input['request_key'])->first();
            if ($existing !== null) {
                return $existing;
            }

            if ($current->isSuspended()) {
                throw ValidationException::withMessages(['generation' => 'This website is suspended, so AI generation is unavailable.']);
            }

            if (blank(config('services.openai.key'))) {
                throw ValidationException::withMessages(['generation' => 'AI generation is unavailable until an OpenAI API key is configured.']);
            }

            if (blank($current->website_brief) && filled($input['description'] ?? null)) {
                $details = ['kind' => 'Other', 'description' => trim($input['description'])] + ($current->website_details ?? []);
                $current->update([
                    'website_details' => $details,
                    'website_brief' => WebsiteBrief::generate($details, $current->name),
                ]);
            }

            if (blank($current->website_brief)) {
                throw ValidationException::withMessages(['generation' => 'Save your website details in Website settings before generating a page.']);
            }

            AiAllowance::reserve($current, AiAllowance::GENERATION, $input['request_key'], 'generation');

            $generation = $site->pageGenerations()->create([
                'idempotency_key' => $input['request_key'],
                'title' => trim($input['title']),
                'slug' => $input['slug'],
                'instruction' => filled($input['instruction'] ?? null) ? trim($input['instruction']) : null,
                'status' => PageGeneration::QUEUED,
            ]);

            DB::afterCommit(function () use ($generation): void {
                try {
                    Bus::dispatch(new GeneratePage($generation->id));
                } catch (Throwable) {
                    $generation->update(['status' => PageGeneration::FAILED]);
                    AiAllowance::release((int) $generation->site_id, AiAllowance::GENERATION, $generation->idempotency_key);
                }
            });

            return $generation;
        }, 3);

        return to_route('page-generations.show', [$site, $generation]);
    }

    /** Shows progress, then opens the new draft in the editor. */
    public function show(Site $site, PageGeneration $pageGeneration): Response|RedirectResponse
    {
        Gate::authorize('view', $site);

        if ($pageGeneration->status === PageGeneration::READY) {
            $page = $site->pages()->find($pageGeneration->page_id);
            if ($page !== null) {
                Inertia::flash('toast', ['type' => 'success', 'message' => 'Page generated. It is a private draft until you publish it.']);

                return to_route('pages.edit', [$site, $page]);
            }
        }

        return Inertia::render('page-generations/show', [
            'site' => $site->only('id', 'name'),
            'generation' => [
                'id' => $pageGeneration->id,
                'title' => $pageGeneration->title,
                'slug' => $pageGeneration->slug,
                'status' => $pageGeneration->status,
                'queueDelayed' => $pageGeneration->status === PageGeneration::QUEUED
                    && $pageGeneration->created_at?->lte(now()->subMinutes(2)),
                // A finished page that was since deleted has nothing to open.
                'pageGone' => $pageGeneration->status === PageGeneration::READY,
            ],
        ]);
    }
}
