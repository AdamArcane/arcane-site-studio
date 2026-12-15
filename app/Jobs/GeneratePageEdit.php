<?php

namespace App\Jobs;

use App\Billing\AiAllowance;
use App\Models\AiUsageRecord;
use App\Models\PageEditProposal;
use App\SiteGeneration\PageEditGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Throwable;

class GeneratePageEdit implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 75;

    public bool $failOnTimeout = true;

    public function __construct(public int $proposalId) {}

    public function handle(PageEditGenerator $generator): void
    {
        $proposal = PageEditProposal::query()->find($this->proposalId);
        if ($proposal === null || ! PageEditProposal::query()->whereKey($this->proposalId)
            ->where('status', PageEditProposal::QUEUED)
            ->update(['status' => PageEditProposal::GENERATING])) {
            return;
        }

        try {
            $site = $proposal->page->site;
            if ($site->isSuspended()) {
                $this->markFailed();

                return;
            }
            $document = Context::scope(
                fn () => $generator->generate($proposal->instruction, $proposal->source_document),
                hidden: [AiUsageRecord::CONTEXT => [
                    'user_id' => $site->user_id,
                    'site_id' => $site->id,
                    'request_key' => $proposal->request_key,
                ]],
            );
            $proposal->update(['document' => $document, 'status' => PageEditProposal::READY]);
            AiAllowance::settle((int) $site->getKey(), AiAllowance::EDIT, $proposal->request_key);
        } catch (Throwable $exception) {
            $this->markFailed();
            Log::warning('Page edit generation failed.', [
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
        $failed = PageEditProposal::query()->whereKey($this->proposalId)
            ->whereIn('status', [PageEditProposal::QUEUED, PageEditProposal::GENERATING])
            ->update(['status' => PageEditProposal::FAILED]);
        $proposal = $failed ? PageEditProposal::query()->find($this->proposalId) : null;
        if ($proposal !== null) {
            AiAllowance::release((int) $proposal->page->site->getKey(), AiAllowance::EDIT, $proposal->request_key);
        }
    }
}
