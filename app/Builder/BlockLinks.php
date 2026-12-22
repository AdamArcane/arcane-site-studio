<?php

namespace App\Builder;

use Closure;
use Illuminate\Support\Facades\Validator;

class BlockLinks
{
    public const PHONE = '/^\+?[0-9][0-9 ().-]{2,29}$/D';

    private const EMBEDS = [
        'Video' => '~^https://(?:(?:www\.)?youtube\.com/(?:watch\?v=|(?:embed|shorts)/)|youtu\.be/)[A-Za-z0-9_-]{11}(?:[?&#][^\s]*)?$|^https://(?:(?:www\.)?vimeo\.com/|player\.vimeo\.com/video/)[0-9]+/?$~D',
        'Booking' => '~^https://calendly\.com/[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)?/?$~D',
        'Map' => '#^https://www\.google\.com/maps/embed\?pb=[A-Za-z0-9%!.~_()*+,;=:@/?-]+$#D',
    ];

    /** A visitor's querystring value, such as {{query.name}} or {{query.name|there}}. Keep in step with query-values.ts. */
    public const QUERY_PLACEHOLDER = '/\{\{\s*query\.[A-Za-z0-9_-]{1,40}(?:\|[^{}|<>]{0,80})?\s*\}\}/';

    public static function link(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! self::isLink($value)) {
                $fail('Use an HTTPS link, a page path such as /about, or an anchor such as #section-faq. Query values such as {{query.ref}} can follow the host.');
            }
        };
    }

    public static function isLink(string $value): bool
    {
        return (bool) preg_match('~^/(?:[a-z0-9]+(?:-[a-z0-9]+)*)?(?:#section-[a-z0-9]+(?:-[a-z0-9]+)*)?$~D', $value)
            || (bool) preg_match('~^#section-[a-z0-9]+(?:-[a-z0-9]+)*$~D', $value)
            || self::isHttpsLink($value);
    }

    /** Placeholders may sit in the path, query, or fragment, never in the scheme or host. */
    private static function isHttpsLink(string $value): bool
    {
        if (preg_match(self::QUERY_PLACEHOLDER, $value)) {
            if (! preg_match('~^https://[^/?#{]+[/?#]~', $value)) {
                return false;
            }
            $value = preg_replace(self::QUERY_PLACEHOLDER, 'x', $value);
        }

        return Validator::make(['url' => $value], ['url' => 'url:https'])->passes();
    }

    public static function embed(string $type): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($type): void {
            if (! is_string($value) || ! preg_match(self::EMBEDS[$type], $value)) {
                $fail('Enter a supported HTTPS link for this embed.');
            }
        };
    }
}
