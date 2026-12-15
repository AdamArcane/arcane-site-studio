<?php

namespace App\SiteGeneration;

interface PageGenerator
{
    /**
     * Write the sections of one page. The result is raw provider output; pass it
     * to GeneratedPage before trusting it.
     *
     * @param  list<array{title: string, slug: string}>  $existingPages
     * @return array<string, mixed>
     */
    public function generate(string $siteName, string $brief, string $title, string $slug, ?string $instruction, array $existingPages): array;
}
