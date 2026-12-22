<?php

namespace App\Builder;

use App\Rules\RichTextBody;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class BlockSchema
{
    public const AI_EDITABLE = ['Hero', 'Text', 'CallToAction', 'ImageText', 'ContactForm'];

    private const COLUMN_BLOCKS = ['Text', 'Image', 'ButtonGroup', 'SocialLinks', 'ClickToCall'];

    /**
     * @param  list<string>  $ids
     * @param  list<string>  $anchors
     */
    public static function validate(mixed $section, array &$ids, array &$anchors, bool $nested = false): ?string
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

        $rules += BlockAppearance::rules($type, $type === 'CallToAction' ? 'ctaStyle' : 'contentStyle')
            + BlockAppearance::rules('Container', 'presentation.container');
        $rules += [
            'presentation' => ['sometimes', 'array:tone,alignment,spacing,width,anchor,classes,visibility,container'],
            'presentation.tone' => ['sometimes', 'in:default,surface,tint,accent,custom'],
            'presentation.alignment' => ['sometimes', 'in:default,left,center,right'],
            'presentation.spacing' => ['sometimes', 'in:default,compact,spacious'],
            'presentation.width' => ['sometimes', 'in:default,narrow,wide'],
            'presentation.anchor' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'],
            'presentation.classes' => ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9 -]*$/D'],
            'presentation.visibility' => ['sometimes', 'in:all,mobile,desktop,hidden,desktop-only,tablet,mobile-tablet,mobile-desktop'],
        ];

        $allowed = array_filter(array_keys($rules), fn (string $key) => ! str_contains($key, '.'));
        $validator = Validator::make(['props' => $props], ['props' => 'array:id,'.implode(',', $allowed)]
            + array_combine(array_map(fn (string $key) => 'props.'.$key, array_keys($rules)), $rules));
        if ($validator->fails()) {
            return $validator->errors()->first();
        }

        $ids[] = $id;
        $anchor = $props['presentation']['anchor'] ?? null;
        if (is_string($anchor)) {
            $anchors[] = $anchor;
        }
        if ($type === 'Columns') {
            foreach ([...$props['left'], ...$props['right']] as $item) {
                $error = self::validate($item, $ids, $anchors, nested: true);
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
            'Hero' => $copy + $image + [
                'layout' => ['sometimes', 'in:split,centered,image'],
                'eyebrow' => ['sometimes', ...self::optional(80)],
                'linkLabel' => ['sometimes', ...self::optional(80)],
                'linkUrl' => ['sometimes', 'nullable', 'string', 'max:2048', BlockLinks::link()],
                'secondaryLabel' => ['sometimes', ...self::optional(80)],
                'secondaryUrl' => ['sometimes', 'nullable', 'string', 'max:2048', BlockLinks::link()],
            ],
            'ContactForm' => $copy + $legacyImage + [
                'confirmation' => ['sometimes', 'boolean:strict'],
                'confirmationMessage' => self::optional(1000),
                'confirmationSignOff' => self::optional(200),
            ],
            // A rich text block can have no heading; the page then shows none.
            'Text' => ['heading' => self::optional(160)] + $copy + $legacyImage + [
                'layout' => ['sometimes', 'in:default,centered,columns'],
                'bodyHtml' => ['bail', 'sometimes', 'nullable', 'string', 'max:32000', 'prohibits:props.body', new RichTextBody],
            ],
            'CallToAction' => $copy + $legacyImage + [
                'linkLabel' => self::text(80),
                'linkUrl' => ['required', 'string', 'max:2048', BlockLinks::link()],
                'linkIcon' => ['nullable', 'string', 'max:80', 'regex:/^lucide:[A-Z][a-zA-Z0-9]*$/D'],
            ],
            'ImageText' => $copy + $image,
            'Services' => $copy + self::rows($offer + $image, 12) + ['layout' => ['sometimes', 'in:cards,icons,rows']],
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
            'ButtonGroup' => $links,
            'SocialLinks' => self::rows([
                'label' => self::text(80),
                'url' => ['present', 'nullable', 'string', 'max:2048', BlockLinks::link()],
                'icon' => ['sometimes', 'string', 'max:80', 'regex:/^(?:auto|instagram|facebook|tiktok|youtube|linkedin|x|github|link|globe|lucide:[A-Z][a-zA-Z0-9]*)$/D'],
            ], 8) + [
                'buttonStyle' => ['sometimes', 'string', 'in:outline,solid,brand'],
                'buttonLayout' => ['sometimes', 'string', 'in:row,stack,icon-top'],
                'labelDisplay' => ['sometimes', 'string', 'in:show,hide'],
                'iconShape' => ['sometimes', 'string', 'in:none,circle,square,rounded'],
                'iconSize' => ['sometimes', Rule::anyOf([
                    ['integer:strict', 'min:12', 'max:48'],
                    ['string', 'in:small,medium,large'],
                ])],
                'iconColor' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
                'iconBackground' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            ],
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
