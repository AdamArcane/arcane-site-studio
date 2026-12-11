<?php

namespace App\SiteGeneration;

interface SiteGenerator
{
    /** @return array<string, mixed> */
    public function generate(string $siteName, string $brief): array;
}
