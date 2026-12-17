<?php

namespace App\Jobs;

use App\Billing\AiAllowance;
use App\Models\AiUsageRecord;
use App\Models\PageGeneration;
use App\Models\Site;
use App\SiteGeneration\GeneratedPage;
use App\SiteGeneration\PageGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class GeneratePage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 240;

    public bool $failOnTimeout = true;

    public function __construct(public int $generationId) {}

    public function handle(PageGenerator $generator): void
    {
        $generation = PageGeneration::query()->with('site')->find($this->generationId);
        if ($generation === null || ! PageGeneration::query()->whereKey($this->generationId)
            ->where('status', PageGeneration::QUEUED)
            ->update(['status' => PageGeneration::GENERATING])) {
            return;
        }

        $site = $generation->site;
        if ($site->isSuspended() || blank($site->website_brief)) {
            $this->markFailed();

            return;
        }

        // Leaves time inside the job's limit to save the page after the last photo.
        $photoDeadline = now()->getTimestamp() + $this->timeout - 60;

        try {
            $existing = array_values($site->pages()->oldest('id')->limit(30)->get(['title', 'slug'])
                ->map(fn ($page): array => ['title' => $page->title, 'slug' => $page->slug])->all());
            $slugs = [...array_column($existing, 'slug'), $generation->slug];

            $document = Context::scope(function () use ($generator, $generation, $site, $existing, $slugs, $photoDeadline): array {
                $output = $generator->generate(
                    $site->name,
                    (string) $site->website_brief,
                    $generation->title,
                    $generation->slug,
                    $generation->instruction,
                    $existing,
                );

                return GeneratedPage::document($output, $slugs, $site, $photoDeadline);
            }, hidden: [AiUsageRecord::CONTEXT => [
                'user_id' => $site->user_id,
                'site_id' => $site->id,
                'request_key' => $generation->idempotency_key,
            ]]);

            DB::transaction(function () use ($generation, $document): void {
                $site = Site::query()->lockForUpdate()->findOrFail($generation->site_id);
                $current = $site->pageGenerations()->whereKey($generation->id)->lockForUpdate()->firstOrFail();
                if ($current->status !== PageGeneration::GENERATING) {
                    return;
                }

                $page = $site->pages()->create([
                    'title' => $current->title,
                    'slug' => $current->slug,
                    'content' => $document,
                ]);
                $current->update(['status' => PageGeneration::READY, 'page_id' => $page->getKey()]);
                AiAllowance::settle((int) $site->getKey(), AiAllowance::GENERATION, $current->idempotency_key);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            // The path was taken while the request was queued. Nothing is overwritten.
            $this->markFailed();
        } catch (Throwable $exception) {
            $this->markFailed();
            Log::warning('Page generation failed.', [
                'generation_id' => $this->generationId,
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
        $failed = PageGeneration::query()->whereKey($this->generationId)
            ->whereIn('status', [PageGeneration::QUEUED, PageGeneration::GENERATING])
            ->update(['status' => PageGeneration::FAILED]);
        $generation = $failed ? PageGeneration::query()->find($this->generationId) : null;
        if ($generation !== null) {
            AiAllowance::release((int) $generation->site_id, AiAllowance::GENERATION, $generation->idempotency_key);
        }
    }
}
