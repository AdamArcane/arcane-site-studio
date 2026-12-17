<?php

namespace App\Publishing;

/** An owner's own CSS, written into a style element on their pages. */
class CustomCss
{
    public const MAX_LENGTH = 20000;

    /**
     * A style element ends at the first "</", so escape it: otherwise saved CSS
     * could close the element and add markup or scripts. CSS reads "\/" as "/".
     */
    public static function forStyleElement(?string $css): ?string
    {
        return $css === null || $css === '' ? null : str_replace('</', '<\/', $css);
    }
}
