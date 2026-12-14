<?php

namespace App;

/** The operator's own terms and privacy policy, written in Markdown. */
class LegalDocuments
{
    public const NAMES = ['terms', 'privacy'];

    /** Both documents must exist, because each links to the other. */
    public static function available(): bool
    {
        return collect(self::NAMES)->every(fn (string $name): bool => self::file($name) !== null);
    }

    public static function file(string $name): ?string
    {
        $directory = trim((string) config('legal.path'));
        if ($directory === '') {
            return null;
        }

        $directory = str_starts_with($directory, '/') ? $directory : base_path($directory);
        $file = rtrim($directory, '/')."/{$name}.md";

        return is_file($file) ? $file : null;
    }
}
