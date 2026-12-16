<?php

namespace App\SiteGeneration;

/**
 * Builds the blocks the assistant adds. The provider supplies copy, layout, and
 * the owner's own links. Pictures, addresses, hours, and phone numbers are left
 * empty for the owner to fill in.
 */
class AssistantBlocks
{
    public const TYPES = [
        'Hero', 'Text', 'ImageText', 'Services', 'Gallery', 'Testimonials', 'Faq', 'BusinessInfo', 'Pricing', 'Team',
        'ContactForm', 'CallToAction', 'Image', 'ButtonGroup', 'SocialLinks', 'ClickToCall', 'Video', 'Booking', 'Map', 'Columns',
    ];

    /** The layout choices of each block type. Columns stores its choice as `width`. */
    public const LAYOUTS = [
        'Hero' => ['split', 'centered', 'image'],
        'Text' => ['default', 'centered', 'columns'],
        'Services' => ['cards', 'icons', 'rows'],
        'Columns' => ['equal', 'left', 'right'],
    ];

    public static function layoutKey(string $type): string
    {
        return $type === 'Columns' ? 'width' : 'layout';
    }

    /**
     * @param  list<array{title: string|null, text: string|null, detail: string|null, price: string|null, url: string|null}>  $items
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    public static function make(string $type, string $id, array $section, array $items): array
    {
        $copy = ['id' => $id, 'heading' => $section['heading'], 'body' => $section['body']];
        $picture = ['assetId' => null, 'alt' => null];

        return match ($type) {
            'Hero' => $copy + $picture + ['layout' => 'centered'] + self::button($section),
            'Text' => $copy,
            'ImageText' => $copy + $picture,
            'CallToAction' => $copy + ['linkLabel' => $section['linkLabel'], 'linkUrl' => $section['linkUrl']],
            'ContactForm' => $copy + ['confirmation' => false],
            'Services' => $copy + ['layout' => 'cards', 'items' => array_map(fn (array $item) => [
                'title' => $item['title'], 'body' => $item['text'], 'price' => $item['price'], 'url' => null, 'linkLabel' => null,
            ] + $picture, $items)],
            'Pricing' => $copy + ['items' => array_map(fn (array $item) => [
                'title' => $item['title'], 'body' => $item['text'], 'price' => $item['price'], 'url' => null, 'linkLabel' => null,
            ], $items)],
            'Faq' => $copy + ['items' => array_map(fn (array $item) => [
                'question' => $item['title'], 'answer' => $item['text'],
            ], $items)],
            'Testimonials' => $copy + ['items' => array_map(fn (array $item) => [
                'quote' => $item['text'], 'name' => $item['title'], 'detail' => $item['detail'],
            ], $items)],
            'Team' => $copy + ['items' => array_map(fn (array $item) => [
                'name' => $item['title'], 'role' => $item['detail'], 'body' => $item['text'],
            ] + $picture, $items)],
            'Gallery' => $copy + ['items' => []],
            'BusinessInfo' => $copy + ['address' => null, 'hours' => null, 'phone' => null, 'directions' => null],
            'Video', 'Booking', 'Map' => $copy + ['url' => $section['linkUrl']],
            'Image' => ['id' => $id, 'caption' => null] + $picture,
            'ClickToCall' => ['id' => $id, 'label' => $section['heading'], 'phone' => null],
            'ButtonGroup' => ['id' => $id, 'items' => array_map(fn (array $item) => [
                'label' => $item['title'], 'url' => $item['url'],
            ], $items)],
            'SocialLinks' => ['id' => $id, 'items' => $items === []
                ? array_map(fn (string $label) => ['label' => $label, 'url' => null], ['Instagram', 'Facebook', 'TikTok', 'YouTube', 'LinkedIn'])
                : array_map(fn (array $item) => ['label' => $item['title'], 'url' => $item['url']], $items)],
            'Columns' => [
                'id' => $id,
                'width' => 'equal',
                'left' => self::column($id.'-left', $items[0] ?? null),
                'right' => self::column($id.'-right', $items[1] ?? null),
            ],
            default => $copy,
        };
    }

    /**
     * @param  array<string, mixed>  $section
     * @return array<string, mixed>
     */
    private static function button(array $section): array
    {
        return $section['linkLabel'] !== null && $section['linkUrl'] !== null
            ? ['linkLabel' => $section['linkLabel'], 'linkUrl' => $section['linkUrl']]
            : [];
    }

    /**
     * @param  array{title: string|null, text: string|null}|null  $item
     * @return list<array<string, mixed>>
     */
    private static function column(string $id, ?array $item): array
    {
        return $item === null ? [] : [['type' => 'Text', 'props' => ['id' => $id, 'heading' => $item['title'], 'body' => $item['text']]]];
    }
}
