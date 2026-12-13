<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class RichTextBody implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Tiptap emits these tags, with a numeric start for a pasted numbered list.
        // Reject every other literal opening bracket, including tags with attributes.
        $text = is_string($value)
            ? preg_replace('~</?(?:p|strong|em|u|s|ul|ol|li)>|<br\s*/?>|<ol start="-?[0-9]{1,10}">~', '', $value)
            : null;

        if ($text === null || str_contains($text, '<')) {
            $fail('The text body contains unsupported formatting.');

            return;
        }

        if (mb_strlen(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) > 4000) {
            $fail('The text body can contain up to 4,000 characters.');
        }
    }
}
