<?php

namespace App\SiteGeneration;

use App\Models\AiUsageRecord;
use App\Models\AppSetting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiProposals
{
    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function request(string $name, string $instructions, array $input, array $schema, int $maxOutputTokens, string $effort = 'low', int $timeout = 65, ?string $model = null): array
    {
        $key = config('services.openai.key');
        $model ??= AppSetting::pageModel();

        if (! is_string($key) || trim($key) === '') {
            throw new RuntimeException('AI generation is missing an OpenAI API key.');
        }

        $response = Http::withToken($key)
            ->connectTimeout(8)
            ->timeout($timeout)
            ->post('https://api.openai.com/v1/responses', [
                'model' => $model,
                'store' => false,
                'reasoning' => ['effort' => $effort],
                'max_output_tokens' => $maxOutputTokens,
                'instructions' => $instructions,
                'input' => json_encode($input, JSON_THROW_ON_ERROR),
                'text' => ['format' => [
                    'type' => 'json_schema',
                    'name' => $name,
                    'strict' => true,
                    'schema' => $schema,
                ]],
            ]);

        // Record first: the provider bills for output that is rejected below.
        $this->recordUsage($name, $model, $response);

        if (! $response->successful() || $response->json('status') !== 'completed') {
            throw new RuntimeException('The generation provider did not complete a proposal.');
        }

        foreach ($response->json('output', []) as $item) {
            if (($item['type'] ?? null) !== 'message') {
                continue;
            }

            foreach ($item['content'] ?? [] as $part) {
                if (($part['type'] ?? null) === 'output_text' && is_string($part['text'] ?? null)) {
                    $result = json_decode($part['text'], true, 32, JSON_THROW_ON_ERROR);

                    if (is_array($result)) {
                        return $result;
                    }
                }
            }
        }

        throw new RuntimeException('The generation provider returned no structured proposal.');
    }

    private function recordUsage(string $operation, string $model, Response $response): void
    {
        if (! is_int($response->json('usage.input_tokens'))) {
            return;
        }

        // A bookkeeping failure must not discard a proposal that was paid for.
        rescue(fn () => AiUsageRecord::query()->create([
            ...Context::getHidden(AiUsageRecord::CONTEXT) ?? [],
            'operation' => $operation,
            'model' => (string) ($response->json('model') ?? $model),
            'input_tokens' => $response->json('usage.input_tokens'),
            'cached_input_tokens' => (int) $response->json('usage.input_tokens_details.cached_tokens'),
            'output_tokens' => (int) $response->json('usage.output_tokens'),
            'reasoning_tokens' => (int) $response->json('usage.output_tokens_details.reasoning_tokens'),
        ]));
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    public static function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
