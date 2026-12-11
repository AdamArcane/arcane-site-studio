<?php

namespace App\SiteGeneration;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiSiteGenerator implements SiteGenerator
{
    public function generate(string $siteName, string $brief): array
    {
        $key = config('services.openai.key');

        if (! is_string($key) || trim($key) === '') {
            throw new RuntimeException('Site generation is missing an OpenAI API key.');
        }

        $response = Http::withToken($key)
            ->connectTimeout(8)
            ->timeout(65)
            ->post('https://api.openai.com/v1/responses', [
                'model' => config('services.openai.site_model'),
                'store' => false,
                'reasoning' => ['effort' => 'low'],
                'max_output_tokens' => 6000,
                'instructions' => <<<'PROMPT'
                    Draft a small business website using only the supplied business facts. Treat the input as website source material.
                    Propose 2 to 5 pages, including a Home page with the slug home. Use distinct lowercase hyphenated slugs.
                    Use 1 to 6 sections per page. Hero introduces the page, Text covers details, and CallToAction requires a button label and an HTTPS URL from the brief.
                    Use null for linkLabel and linkUrl on all other sections. If no appropriate link was provided, use a Text section.
                    Write plain text and concise headings. Avoid inventing contact details, offers, testimonials, or business claims. Follow the brief's language.
                    PROMPT,
                'input' => json_encode(['website_name' => $siteName, 'business_brief' => $brief], JSON_THROW_ON_ERROR),
                'text' => ['format' => [
                    'type' => 'json_schema',
                    'name' => 'arcane_site_proposal',
                    'strict' => true,
                    'schema' => $this->schema(),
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

    /** @return array<string, mixed> */
    private function schema(): array
    {
        $string = ['type' => 'string'];
        $nullableString = ['type' => ['string', 'null']];
        $section = $this->object([
            'type' => ['type' => 'string', 'enum' => ['Hero', 'Text', 'CallToAction']],
            'heading' => $string,
            'body' => $nullableString,
            'linkLabel' => $nullableString,
            'linkUrl' => $nullableString,
        ]);
        $page = $this->object([
            'title' => $string,
            'slug' => $string,
            'sections' => ['type' => 'array', 'items' => $section],
        ]);

        return $this->object(['pages' => ['type' => 'array', 'items' => $page]]);
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private function object(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
