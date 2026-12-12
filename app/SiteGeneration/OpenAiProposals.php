<?php

namespace App\SiteGeneration;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiProposals
{
    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function request(string $name, string $instructions, array $input, array $schema, int $maxOutputTokens): array
    {
        $key = config('services.openai.key');

        if (! is_string($key) || trim($key) === '') {
            throw new RuntimeException('AI generation is missing an OpenAI API key.');
        }

        $response = Http::withToken($key)
            ->connectTimeout(8)
            ->timeout(65)
            ->post('https://api.openai.com/v1/responses', [
                'model' => config('services.openai.site_model'),
                'store' => false,
                'reasoning' => ['effort' => 'low'],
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
