<?php

namespace App\Builder;

use Illuminate\Support\Facades\Validator;

class BlockSchema
{
    public const AI_EDITABLE = ['Hero', 'Text', 'CallToAction', 'ImageText', 'ContactForm'];

    private const COLUMN_BLOCKS = ['Text', 'Image', 'ButtonGroup', 'SocialLinks', 'ClickToCall'];

    /**
     * @param  list<string>  $ids
     */
    public static function validate(mixed $section, array &$ids, bool $nested = false): ?string
    {
        $envelope = Validator::make(['section' => $section], [
            'section' => ['required', 'array:type,props'],
            'section.type' => ['required', 'string'],
            'section.props' => ['required', 'array'],
        ]);

        if ($envelope->fails()) {
            return $envelope->errors()->first();
        }

        $type = $section['type'];
        $props = $section['props'];
        $id = $props['id'] ?? null;
        if (! is_string($id) || trim($id) === '' || mb_strlen($id) > 100) {
            return 'Each block needs a valid ID.';
        }
        if ($nested && ! in_array($type, self::COLUMN_BLOCKS, true)) {
            return 'Columns can contain text, images, buttons, social links, and click-to-call blocks.';
        }

        $rules = self::rules($type);
        if ($rules === null) {
            return 'Choose a supported section or widget.';
        }

        $allowed = array_filter(array_keys($rules), fn (string $key) => ! str_contains($key, '.'));
        $validator = Validator::make(['props' => $props], ['props' => 'array:id,'.implode(',', $allowed)]
            + array_combine(array_map(fn (string $key) => 'props.'.$key, array_keys($rules)), $rules));
        if ($validator->fails()) {
            return $validator->errors()->first();
        }

        $ids[] = $id;
        if ($type === 'Columns') {
            foreach ([...$props['left'], ...$props['right']] as $item) {
                $error = self::validate($item, $ids, nested: true);
                if ($error !== null) {
                    return $error;
                }
            }
        }

        return null;
    }

    /** @return array<string, array<int, mixed>>|null */
    private static function rules(string $type): ?array
    {
        $copy = ['heading' => self::text(160), 'body' => ['present', ...self::optional(4000)]];
        $image = ['assetId' => ['nullable', 'uuid'], 'alt' => self::optional(250)];
        // Some legacy drafts include empty image properties on non-image sections.
        $legacyImage = ['assetId' => ['prohibited', 'nullable', 'uuid'], 'alt' => ['prohibited', ...self::optional(250)]];
        $links = self::rows(['label' => self::text(80), 'url' => ['required', 'string', 'max:2048', BlockLinks::link()]], 8);
        $offer = [
            'title' => self::text(120), 'body' => self::optional(1200), 'price' => self::optional(80),
            'url' => ['nullable', 'string', 'max:2048', BlockLinks::link()], 'linkLabel' => self::optional(80),
        ];

        return match ($type) {
            'Hero', 'Text', 'ContactForm' => $copy + $legacyImage,
            'CallToAction' => $copy + $legacyImage + ['linkLabel' => self::text(80), 'linkUrl' => ['required', 'url:https', 'max:2048']],
            'ImageText' => $copy + $image,
            'Services' => $copy + self::rows($offer + $image, 12),
            'Gallery' => $copy + self::rows($image + ['caption' => self::optional(250)], 24),
            'Testimonials' => $copy + self::rows(['quote' => self::text(1200), 'name' => self::text(120), 'detail' => self::optional(120)], 12),
            'Faq' => $copy + self::rows(['question' => self::text(160), 'answer' => self::text(1600)], 16),
            'BusinessInfo' => $copy + [
                'address' => self::optional(500), 'hours' => self::optional(800),
                'phone' => ['nullable', 'string', 'regex:'.BlockLinks::PHONE],
                'directions' => ['nullable', 'url:https', 'max:2048'],
            ],
            'Pricing' => $copy + self::rows($offer, 8),
            'Team' => $copy + self::rows(['name' => self::text(120), 'role' => self::optional(120), 'body' => self::optional(1200)] + $image, 12),
            'ButtonGroup', 'SocialLinks' => $links,
            'Image' => $image + ['caption' => self::optional(250)],
            'ClickToCall' => ['label' => self::text(80), 'phone' => ['nullable', 'string', 'regex:'.BlockLinks::PHONE]],
            'Video', 'Booking', 'Map' => $copy + ['url' => ['nullable', 'string', 'max:8192', BlockLinks::embed($type)]],
            'Columns' => ['left' => ['present', 'array', 'list', 'max:8'], 'right' => ['present', 'array', 'list', 'max:8'], 'width' => ['required', 'in:equal,left,right']],
            default => null,
        };
    }

    /** @return list<string> */
    private static function text(int $length): array
    {
        return ['required', 'string', 'max:'.$length];
    }

    /** @return list<string> */
    private static function optional(int $length): array
    {
        return ['nullable', 'string', 'max:'.$length];
    }

    /**
     * @param  array<string, list<mixed>>  $fields
     * @return array<string, list<mixed>>
     */
    private static function rows(array $fields, int $limit): array
    {
        $rules = [
            'items' => ['present', 'array', 'list', 'max:'.$limit],
            'items.*' => ['required', 'array:'.implode(',', array_keys($fields))],
        ];

        foreach ($fields as $field => $checks) {
            $rules['items.*.'.$field] = $checks;
        }

        return $rules;
    }
}
