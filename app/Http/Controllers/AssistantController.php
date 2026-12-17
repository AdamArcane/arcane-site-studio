<?php

namespace App\Http\Controllers;

use App\Billing\AiAllowance;
use App\Jobs\GenerateAssistantReply;
use App\Models\AssistantMessage;
use App\Models\Page;
use App\Models\Site;
use App\Models\SiteImage;
use App\Rules\PuckDocument;
use App\SiteDesign\SiteDesign;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The editor assistant. One conversation per website; each turn belongs to the
 * page it was asked about, and only that page can receive its changes. The
 * editor applies them, so this controller never writes a draft.
 */
class AssistantController extends Controller
{
    private const SHOWN = 30;

    public function index(Site $site, Page $page): JsonResponse
    {
        Gate::authorize('view', $page);

        $messages = $site->assistantMessages()->with('page:id,title')
            ->latest('id')->limit(self::SHOWN)->get()->reverse()->values();

        return response()->json([
            'available' => filled(config('services.openai.key')),
            'requestKey' => (string) Str::uuid(),
            'allowance' => AiAllowance::for($site, AiAllowance::MESSAGE),
            'editAllowance' => AiAllowance::for($site, AiAllowance::EDIT),
            'messages' => $messages->map(fn (AssistantMessage $message) => $this->present($message, $page)),
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function store(Request $request, Site $site, Page $page): JsonResponse
    {
        Gate::authorize('update', $page);
        $input = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'request_key' => ['required', 'uuid'],
            'version' => ['required', 'integer', 'min:1'],
            'block_id' => ['nullable', 'string', 'max:100'],
        ]);

        $message = DB::transaction(function () use ($site, $page, $input): AssistantMessage {
            // Locking the website keeps two tabs from starting turns together.
            Site::query()->whereKey($site->getKey())->lockForUpdate()->firstOrFail();
            $existing = $site->assistantMessages()->where('request_key', $input['request_key'])->first();
            if ($existing !== null) {
                return $existing;
            }

            if ($site->isSuspended()) {
                throw ValidationException::withMessages(['message' => 'This website is suspended, so the assistant is unavailable.']);
            }
            if (blank(config('services.openai.key'))) {
                throw ValidationException::withMessages(['message' => 'The assistant is unavailable until an OpenAI API key is configured.']);
            }

            $current = $site->pages()->whereKey($page->getKey())->lockForUpdate()->firstOrFail();
            if ($current->draft_version !== (int) $input['version']) {
                throw ValidationException::withMessages(['version' => 'The saved draft changed. Reload the editor, then try again.']);
            }

            $working = $site->assistantMessages()
                ->whereIn('status', [AssistantMessage::QUEUED, AssistantMessage::GENERATING])
                ->where('created_at', '>', now()->subMinutes(AssistantMessage::STALE_MINUTES));
            if ($working->exists()) {
                throw ValidationException::withMessages(['message' => 'The assistant is still answering your last message.']);
            }

            AiAllowance::reserve($site, AiAllowance::MESSAGE, $input['request_key'], 'message');
            // Questions still work once the edit allowance is used up.
            $canEdit = true;
            try {
                AiAllowance::reserve($site, AiAllowance::EDIT, $input['request_key'], 'message');
            } catch (ValidationException) {
                $canEdit = false;
            }

            $message = $current->assistantMessages()->create([
                'site_id' => $site->getKey(),
                'request_key' => $input['request_key'],
                'message' => trim($input['message']),
                'block_id' => $input['block_id'] ?? null,
                'can_edit' => $canEdit,
                'status' => AssistantMessage::QUEUED,
                'source_document' => PuckDocument::forEditor($current->content),
            ]);

            DB::afterCommit(function () use ($message): void {
                try {
                    Bus::dispatch(new GenerateAssistantReply($message->id));
                } catch (Throwable) {
                    GenerateAssistantReply::fail($message->id);
                }
            });

            return $message;
        }, 3);

        return response()->json(['message' => $this->present($message->refresh(), $page)]);
    }

    /** Records what the editor did with a change. */
    public function update(Request $request, Site $site, Page $page, AssistantMessage $assistantMessage): JsonResponse
    {
        Gate::authorize('update', $page);
        $input = $request->validate([
            'changes' => ['present', 'array', 'list', 'max:100'],
            'changes.*' => ['required', 'string', 'max:200'],
            'skipped' => ['present', 'array', 'list', 'max:100'],
            'skipped.*' => ['required', 'string', 'max:200'],
            'undone' => ['required', 'boolean'],
        ]);
        abort_unless($assistantMessage->status === AssistantMessage::READY
            && ($assistantMessage->document !== null || $assistantMessage->applied_at !== null), 409);

        $assistantMessage->update([
            'applied_at' => $assistantMessage->applied_at ?? now(),
            'outcome' => $input,
            // The restore point holds the earlier page from here on.
            'source_document' => null,
            'document' => null,
        ]);

        return response()->json(['message' => $this->present($assistantMessage, $page)]);
    }

    /** @return array<string, mixed> */
    private function present(AssistantMessage $message, Page $page): array
    {
        $here = $message->page_id === $page->getKey();
        $pending = $here && $message->status === AssistantMessage::READY
            && $message->applied_at === null && $message->document !== null;
        $stale = in_array($message->status, [AssistantMessage::QUEUED, AssistantMessage::GENERATING], true)
            && $message->created_at->lte(now()->subMinutes(AssistantMessage::STALE_MINUTES));

        return [
            'id' => $message->id,
            'message' => $message->message,
            'reply' => $message->reply,
            'status' => $stale ? AssistantMessage::FAILED : $message->status,
            'pageTitle' => $message->page?->getAttribute('title'),
            'onThisPage' => $here,
            'createdAt' => $message->created_at->toIso8601String(),
            'applied' => $message->applied_at !== null,
            'outcome' => $message->outcome,
            'change' => $pending ? [
                'base' => PuckDocument::forEditor((array) $message->source_document),
                'result' => PuckDocument::forEditor((array) $message->document),
                // Photos added with the change, which the open editor has not seen.
                'images' => $message->site->images()
                    ->whereIn('id', array_values(array_diff(
                        SiteDesign::imageIds((array) $message->document),
                        SiteDesign::imageIds((array) $message->source_document),
                    )))
                    ->get()->map(fn (SiteImage $image) => [
                        'id' => $image->id,
                        'name' => $image->name,
                        'archived' => $image->archived_at !== null,
                        'url' => route('site-media.show', [$message->site_id, $image], absolute: false),
                    ])->values(),
            ] : null,
        ];
    }
}
