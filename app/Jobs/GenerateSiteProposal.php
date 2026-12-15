<?php

namespace App\Jobs;

use App\Billing\AiAllowance;
use App\Models\AiUsageRecord;
use App\Models\Site;
use App\Models\SiteProposal;
use App\SiteGeneration\ProposalPages;
use App\SiteGeneration\SiteGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateSiteProposal implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public bool $failOnTimeout = true;

    public function __construct(public int $proposalId) {}

    public function handle(SiteGenerator $generator): void
    {
        $proposal = SiteProposal::query()->with('site')->find($this->proposalId);
        if ($proposal === null || ! SiteProposal::query()->whereKey($this->proposalId)
            ->where('status', SiteProposal::QUEUED)
            ->update(['status' => SiteProposal::GENERATING])) {
            return;
        }

        if ($proposal->site->isSuspended()) {
            $this->markFailed();

            return;
        }

        try {
            $output = Context::scope(
                fn () => $generator->generate($proposal->site->name, $proposal->brief),
                hidden: [AiUsageRecord::CONTEXT => [
                    'user_id' => $proposal->site->user_id,
                    'site_id' => $proposal->site_id,
                    'request_key' => $proposal->idempotency_key,
                ]],
            );
            $pages = ProposalPages::fromProvider($output, $proposal->site);
            DB::transaction(function () use ($proposal, $pages): void {
                $site = Site::query()->lockForUpdate()->findOrFail($proposal->site_id);
                $current = $site->proposals()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();
                if ($current->status !== SiteProposal::GENERATING) {
                    return;
                }

                $needsReview = false;
                foreach ($pages as $index => $page) {
                    if (isset($current->source_pages[$page['slug']])
                        || $site->pages()->onlyTrashed()->where('slug', $page['slug'])->exists()) {
                        $needsReview = true;

                        continue;
                    }

                    $draft = $site->pages()->createOrFirst(['slug' => $page['slug']], [
                        'title' => $page['title'],
                        'content' => $page['document'],
                    ]);
                    if ($draft->wasRecentlyCreated) {
                        $pages[$index]['saved_page_id'] = (int) $draft->getKey();
                    } else {
                        $needsReview = true;
                    }
                }

                $current->update([
                    'pages' => $pages,
                    'status' => $needsReview ? SiteProposal::READY : SiteProposal::APPLIED,
                ]);
                AiAllowance::settle((int) $current->site_id, AiAllowance::GENERATION, $current->idempotency_key);
            }, 3);
        } catch (Throwable $exception) {
            $this->markFailed();
            Log::warning('Site proposal generation failed.', [
                'proposal_id' => $this->proposalId,
                'exception_type' => $exception::class,
            ]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed();
    }

    private function markFailed(): void
    {
        $failed = SiteProposal::query()->whereKey($this->proposalId)
            ->whereIn('status', [SiteProposal::QUEUED, SiteProposal::GENERATING])
            ->update(['status' => SiteProposal::FAILED]);
        $proposal = $failed ? SiteProposal::query()->find($this->proposalId) : null;
        if ($proposal !== null) {
            AiAllowance::release((int) $proposal->site_id, AiAllowance::GENERATION, $proposal->idempotency_key);
        }
    }
}
