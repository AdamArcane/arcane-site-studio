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

    public static function link(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && (
                preg_match('~^/(?:[a-z0-9]+(?:-[a-z0-9]+)*)?(?:#section-[a-z0-9]+(?:-[a-z0-9]+)*)?$~D', $value)
                || preg_match('~^#section-[a-z0-9]+(?:-[a-z0-9]+)*$~D', $value)
                || Validator::make(['url' => $value], ['url' => 'url:https'])->passes()
            )) {
                return;
            }

            $fail('Use an HTTPS link, a page path such as /about, or an anchor such as #section-faq.');
        };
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
