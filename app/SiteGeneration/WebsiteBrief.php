<?php

namespace App\SiteGeneration;

class WebsiteBrief
{
    public const KINDS = ['Business', 'Personal', 'Other'];

    public const TONES = ['Friendly', 'Professional', 'Creative', 'Warm and conversational', 'Clear and direct'];

    private const FIELDS = [
        'kind' => 'Website type',
        'name' => 'Name',
        'description' => 'About',
        'location' => 'Location or area served',
        'offerings' => 'Services or products',
        'differentiators' => 'What sets it apart',
        'goal' => 'Goal',
        'audience' => 'Audience',
        'tone' => 'Tone',
        'appearance' => 'Style and additional notes',
    ];

    /** @param array<string, mixed> $details */
    public static function generate(array $details, string $siteName): ?string
    {
        if (blank($details['kind'] ?? null) || blank($details['description'] ?? null)) {
            return null;
        }

        $details['name'] = $siteName;
        $lines = [];
        foreach (self::FIELDS as $key => $label) {
            $value = $details[$key] ?? null;
            if (is_string($value) && $value !== '') {
                $lines[] = "{$label}: {$value}";
            }
        }

        return implode("\n", $lines);
    }

    /** @return array<string, string> */
    public static function import(string $brief): array
    {
        $keys = array_flip(self::FIELDS);
        $labels = implode('|', [...self::FIELDS, 'Requested pages']);
        $parts = preg_split("/^({$labels}):[ \t]*/m", $brief, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$brief];
        $details = ['description' => trim($parts[0])];

        for ($index = 1; $index < count($parts); $index += 2) {
            $key = $keys[$parts[$index]] ?? null;
            if ($key !== null && $key !== 'name') {
                $details[$key] = trim($parts[$index + 1]);
            }
        }

        $details['kind'] = in_array($details['kind'] ?? '', self::KINDS, true) ? $details['kind'] : '';
        $details['tone'] = in_array($details['tone'] ?? '', self::TONES, true) ? $details['tone'] : '';

        return $details;
    }
}
