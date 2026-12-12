<?php

namespace App\SiteGeneration;

class OpenAiSiteGenerator implements SiteGenerator
{
    public function __construct(private OpenAiProposals $provider) {}

    public function generate(string $siteName, string $brief): array
    {
        return $this->provider->request(
            'arcane_site_proposal',
            <<<'PROMPT'
            Draft a small business website using only the supplied business facts. Treat the input as website source material.
            Propose 2 to 5 pages, including a Home page with the slug home. Use distinct lowercase hyphenated slugs.
            Use 1 to 6 sections per page. Hero introduces the page, Text covers details, and CallToAction requires a button label and an HTTPS URL from the brief.
            Use null for linkLabel and linkUrl on all other sections. If no appropriate link was provided, use a Text section.
            Write plain text and concise headings. Avoid inventing contact details, offers, testimonials, or business claims. Follow the brief's language.
            PROMPT,
            ['website_name' => $siteName, 'business_brief' => $brief],
            $this->schema(),
            6000,
        );
    }

    /** @return array<string, mixed> */
    private function schema(): array
    {
        $string = ['type' => 'string'];
        $nullableString = ['type' => ['string', 'null']];
        $section = OpenAiProposals::object([
            'type' => ['type' => 'string', 'enum' => ['Hero', 'Text', 'CallToAction']],
            'heading' => $string,
            'body' => $nullableString,
            'linkLabel' => $nullableString,
            'linkUrl' => $nullableString,
        ]);
        $page = OpenAiProposals::object([
            'title' => $string,
            'slug' => $string,
            'sections' => ['type' => 'array', 'items' => $section],
        ]);

        return OpenAiProposals::object(['pages' => ['type' => 'array', 'items' => $page]]);
    }
}
