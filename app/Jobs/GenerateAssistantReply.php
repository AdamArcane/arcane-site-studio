<?php

namespace App\Jobs;

use App\Billing\AiAllowance;
use App\Models\AiUsageRecord;
use App\Models\AssistantMessage;
use App\SiteGeneration\AssistantResponder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Throwable;

class GenerateAssistantReply implements ShouldQueue
{
    use Queueable;

    /** Earlier turns the provider sees. */
    private const HISTORY = 6;

    public int $tries = 1;

    public int $timeout = 75;

    public bool $failOnTimeout = true;

    public function __construct(public int $messageId) {}

    public function handle(AssistantResponder $responder): void
    {
        $message = AssistantMessage::query()->find($this->messageId);
        if ($message === null || ! AssistantMessage::query()->whereKey($this->messageId)
            ->where('status', AssistantMessage::QUEUED)
            ->update(['status' => AssistantMessage::GENERATING])) {
            return;
        }

        try {
            $site = $message->site;
            $page = $message->page;
            if ($site->isSuspended() || $page === null) {
                self::fail($this->messageId);

                return;
            }

            $earlier = $site->assistantMessages()->with('page:id,title')
                ->where('status', AssistantMessage::READY)->where('id', '<', $message->id)
                ->latest('id')->limit(self::HISTORY)->get()->reverse();

            $result = Context::scope(
                fn () => $responder->respond($message->message, (array) $message->source_document, [
                    'website_name' => $site->getAttribute('name'),
                    'website_brief' => $site->website_brief,
                    'current_page' => $page->getAttribute('title'),
                    'pages' => $site->pages()->get(['title', 'slug'])
                        ->map(fn ($other) => ['title' => $other->getAttribute('title'), 'path' => '/'.$other->getAttribute('slug')])->all(),
                    'selected_block_id' => $message->block_id,
                    'conversation' => $earlier->map(fn (AssistantMessage $turn) => [
                        'page' => $turn->page?->getAttribute('title'),
                        'owner' => $turn->message,
                        'assistant' => $turn->reply,
                    ])->values()->all(),
                    'can_edit' => $message->can_edit,
                ]),
                hidden: [AiUsageRecord::CONTEXT => [
                    'user_id' => $site->user_id,
                    'site_id' => $site->getKey(),
                    'request_key' => $message->request_key,
                ]],
            );

            $changed = $result['document'] !== null;
            $message->update([
                'status' => AssistantMessage::READY,
                'reply' => $result['reply'],
                'document' => $result['document'],
                'source_document' => $changed ? $message->source_document : null,
            ]);
            $siteId = (int) $site->getKey();
            AiAllowance::settle($siteId, AiAllowance::MESSAGE, $message->request_key);
            $changed
                ? AiAllowance::settle($siteId, AiAllowance::EDIT, $message->request_key)
                : AiAllowance::release($siteId, AiAllowance::EDIT, $message->request_key);
        } catch (Throwable $exception) {
            self::fail($this->messageId);
            Log::warning('Assistant reply failed.', [
                'message_id' => $this->messageId,
                'exception_type' => $exception::class,
            ]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        self::fail($this->messageId);
    }

    /** Marks an unfinished turn failed and returns its allowance. */
    public static function fail(int $messageId): void
    {
        $failed = AssistantMessage::query()->whereKey($messageId)
            ->whereIn('status', [AssistantMessage::QUEUED, AssistantMessage::GENERATING])
            ->update(['status' => AssistantMessage::FAILED, 'source_document' => null]);
        $message = $failed ? AssistantMessage::query()->find($messageId) : null;
        if ($message !== null) {
            AiAllowance::release($message->site_id, AiAllowance::MESSAGE, $message->request_key);
            AiAllowance::release($message->site_id, AiAllowance::EDIT, $message->request_key);
        }
    }
}
