<?php

namespace App\Http\Controllers;

use App\Billing\AiAllowance;
use App\Models\AiUsageRecord;
use App\Models\Page;
use App\Models\Site;
use App\Rules\RichTextBody;
use App\SiteGeneration\FieldRewriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Answers within the request, so the owner can carry on editing. Nothing is
 * saved here: the editor applies a suggestion the owner accepts.
 */
class FieldRewriteController extends Controller
{
    public function store(Request $request, Site $site, Page $page, FieldRewriter $rewriter): JsonResponse
    {
        Gate::authorize('update', $page);

        $formatted = $request->input('field') === FieldRewriter::FORMATTED;
        $input = $request->validate([
            'block_type' => ['required', 'string', Rule::in(array_keys(FieldRewriter::FIELDS))],
            'field' => ['required', 'string', 'max:40'],
            // Formatted text is measured by what a reader sees, checked below.
            'text' => ['bail', 'required', 'string', ...($formatted
                ? ['max:'.(FieldRewriter::MAX_TEXT * 4), new RichTextBody]
                : ['max:'.FieldRewriter::MAX_TEXT])],
            'action' => ['required', Rule::in(array_keys(FieldRewriter::ACTIONS))],
            'instruction' => ['nullable', 'required_if:action,custom', 'string', 'max:'.FieldRewriter::MAX_INSTRUCTION],
        ], [
            'text.max' => 'Suggestions work on up to '.number_format(FieldRewriter::MAX_TEXT).' characters at a time.',
            'instruction.required_if' => 'Say what you would like changed.',
        ]);

        if (! isset(FieldRewriter::FIELDS[$input['block_type']][$input['field']])) {
            throw ValidationException::withMessages(['field' => 'AI suggestions are not available for this field.']);
        }
        if ($formatted) {
            $length = mb_strlen(FieldRewriter::visibleText($input['text']));
            if ($length === 0 || $length > FieldRewriter::MAX_TEXT) {
                throw ValidationException::withMessages(['text' => $length === 0
                    ? 'Write something first.'
                    : 'Suggestions work on up to '.number_format(FieldRewriter::MAX_TEXT).' characters at a time.']);
            }
        }
        if ($site->isSuspended()) {
            throw ValidationException::withMessages(['text' => 'This website is suspended, so AI editing is unavailable.']);
        }
        if (blank(config('services.openai.key'))) {
            throw ValidationException::withMessages(['text' => 'AI editing is unavailable until an OpenAI API key is configured.']);
        }

        $key = (string) Str::uuid();
        DB::transaction(fn () => AiAllowance::reserve($site, AiAllowance::REWRITE, $key, 'text'), 3);

        try {
            $suggestion = Context::scope(
                fn () => $rewriter->rewrite(
                    $input['text'],
                    $input['action'],
                    $input['instruction'] ?? null,
                    (string) $site->getAttribute('name'),
                    $input['block_type'],
                    $input['field'],
                ),
                hidden: [AiUsageRecord::CONTEXT => [
                    'user_id' => $site->user_id,
                    'site_id' => $site->getKey(),
                    'request_key' => $key,
                ]],
            );
        } catch (Throwable $exception) {
            AiAllowance::release((int) $site->getKey(), AiAllowance::REWRITE, $key);
            Log::warning('Field rewrite failed.', ['exception_type' => $exception::class]);

            return response()->json(['message' => 'Could not get a suggestion. Try again.'], 502);
        }

        AiAllowance::settle((int) $site->getKey(), AiAllowance::REWRITE, $key);

        return response()->json([
            'suggestion' => $suggestion,
            'allowance' => AiAllowance::for($site, AiAllowance::REWRITE),
        ], headers: ['Cache-Control' => 'private, no-store']);
    }
}
