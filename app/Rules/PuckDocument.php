<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;
use stdClass;

class PuckDocument implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $validator = Validator::make(['document' => $value], [
            'document' => ['required', 'array:root,content,zones'],
            'document.root' => ['present', 'array:props'],
            'document.root.props' => ['sometimes', 'array', 'size:0'],
            'document.zones' => ['sometimes', 'array', 'size:0'],
            'document.content' => ['present', 'array', 'list', 'max:50'],
            'document.content.*' => ['required', 'array:type,props'],
            'document.content.*.type' => ['required', 'in:Hero,Text,CallToAction'],
            'document.content.*.props' => ['required', 'array:id,heading,body,linkLabel,linkUrl'],
            'document.content.*.props.id' => ['required', 'string', 'max:100', 'distinct:strict'],
            'document.content.*.props.heading' => ['required', 'string', 'max:160'],
            'document.content.*.props.body' => ['present', 'nullable', 'string', 'max:4000'],
            'document.content.*.props.linkLabel' => ['required_if:document.content.*.type,CallToAction', 'prohibited_unless:document.content.*.type,CallToAction', 'string', 'max:80'],
            'document.content.*.props.linkUrl' => ['required_if:document.content.*.type,CallToAction', 'prohibited_unless:document.content.*.type,CallToAction', 'url:https', 'max:2048'],
        ]);

        if ($validator->fails()) {
            $fail($validator->errors()->first());
        }
    }

    /** @param array<string, mixed> $document
     * @return array{root: array{props: stdClass}, content: list<array<string, mixed>>}
     */
    public static function forEditor(array $document): array
    {
        // Puck expects an object even when root has no editable properties.
        return [
            'root' => ['props' => new stdClass],
            'content' => $document['content'],
        ];
    }
}
