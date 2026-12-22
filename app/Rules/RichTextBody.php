<?php

namespace App\Rules;

use App\Builder\BlockLinks;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class RichTextBody implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Tiptap emits these tags, with a numeric start for a pasted numbered list
        // and a bare href on links. Reject every other literal opening bracket,
        // including tags with other attributes.
        $text = is_string($value)
            ? preg_replace('~</?(?:p|strong|em|u|s|ul|ol|li|a)>|<br\s*/?>|<ol start="-?[0-9]{1,10}">|<a href="[^"<>]*">~', '', $value)
            : null;

        if ($text === null || str_contains($text, '<')) {
            $fail('The text body contains unsupported formatting.');

            return;
        }

        foreach (self::links($value) as $href) {
            if (strlen($href) > 2048 || ! BlockLinks::isLink($href)) {
                $fail('A link in the text body is not allowed. Use an HTTPS link, a page path such as /about, or an anchor such as #section-faq.');

                return;
            }
        }

        if (mb_strlen(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) > 4000) {
            $fail('The text body can contain up to 4,000 characters.');
        }
    }

    /**
     * The destination of each link, as a browser reads it.
     *
     * @return list<string>
     */
    public static function links(string $html): array
    {
        preg_match_all('~<a href="([^"<>]*)">~', $html, $matches);

        return array_map(fn (string $href) => html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $matches[1]);
    }
}
