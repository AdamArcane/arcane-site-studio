<?php

namespace App\Builder;

use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use LogicException;

class BlockAppearance
{
    /** @return array<string, list<string|In>> */
    public static function rules(string $type, string $property): array
    {
        /** @var array{
         *     blocks: array<string, list<string>>,
         *     container: list<string>,
         *     groups: array<string, list<string>>,
         *     fields: array<string, array{kind: 'number'|'choice'|'color'|'image', min?: int, max?: int, options?: array<array-key, string>}>
         * }|null $registry
         */
        static $registry = null;
        $registry ??= File::json(resource_path('js/builder/style-registry.json'), JSON_THROW_ON_ERROR);
        $groups = $type === 'Container' ? $registry['container'] : ($registry['blocks'][$type] ?? []);
        $keys = array_merge(...array_map(fn (string $group) => $registry['groups'][$group], $groups));
        $rules = [$property => ['nullable', 'array:'.implode(',', $keys)]];

        foreach ($keys as $key) {
            $field = $registry['fields'][$key];
            $constraints = match ($field['kind']) {
                'number' => ['integer:strict', 'min:'.($field['min'] ?? 0), 'max:'.($field['max'] ?? 0)],
                'choice' => ['string', Rule::in(array_map(strval(...), array_keys($field['options'] ?? [])))],
                'color' => ['string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
                'image' => ['string', 'uuid'],
                default => throw new LogicException("Unknown block appearance field type for {$key}."),
            };
            $rules[$property.'.'.$key] = ['sometimes', 'required', ...$constraints];
        }

        return $rules;
    }
}
