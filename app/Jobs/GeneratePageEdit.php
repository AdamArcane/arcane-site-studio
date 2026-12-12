<?php

namespace App\Jobs;

use App\Models\PageEditProposal;
use App\SiteGeneration\PageEditGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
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
            $document = $generator->generate($proposal->instruction, $proposal->source_document);
            $proposal->update(['document' => $document, 'status' => PageEditProposal::READY]);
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
        PageEditProposal::query()->whereKey($this->proposalId)
            ->whereIn('status', [PageEditProposal::QUEUED, PageEditProposal::GENERATING])
            ->update(['status' => PageEditProposal::FAILED]);
    }
}
