<?php

namespace App\Jobs;

use App\Models\SiteProposal;
use App\SiteGeneration\ProposalPages;
use App\SiteGeneration\SiteGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateSiteProposal implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 75;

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

        try {
            $pages = ProposalPages::fromProvider($generator->generate($proposal->site->name, $proposal->brief));
            $proposal->update(['pages' => $pages, 'status' => SiteProposal::READY]);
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
        SiteProposal::query()->whereKey($this->proposalId)
            ->whereIn('status', [SiteProposal::QUEUED, SiteProposal::GENERATING])
            ->update(['status' => SiteProposal::FAILED]);
    }
}
