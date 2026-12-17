<?php

namespace App\SiteDesign;

use App\Billing\Billing;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;

/** @phpstan-import-type Chrome from Site */
class SiteDesign
{
    public const DEFAULT_THEME = [
        'accent' => '#2540d9',
        'surface' => '#ffffff',
        'headingFont' => 'inter',
        'bodyFont' => 'inter',
        'radius' => 'soft',
        'rhythm' => 'alternate',
    ];

    /** Keys match resources/js/builder/theme.ts. The first three are the original system stacks. */
    public const FONTS = [
        'serif', 'sans', 'mono',
        'inter', 'dm-sans', 'manrope', 'jakarta', 'space-grotesk',
        'fraunces', 'playfair', 'lora', 'dm-serif',
    ];

    public const RADII = ['sharp', 'soft', 'round'];

    /** Whether every second content section gets a tinted background. */
    public const RHYTHMS = ['plain', 'alternate'];

    /**
     * Bundled font aliases (vite.config.ts) a theme needs; the system stacks need none.
     *
     * @param  array<string, mixed>  $theme
     * @return list<string>
     */
    public static function fontAliases(array $theme): array
    {
        return array_values(array_unique(array_filter(
            [$theme['headingFont'] ?? null, $theme['bodyFont'] ?? null],
            fn ($font) => is_string($font) && ! in_array($font, ['serif', 'sans', 'mono'], true) && in_array($font, self::FONTS, true),
        )));
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array{siteId: int, stockImages: bool, theme: array<string, string>, images: list<array{id: string, name: string, archived: bool, url: string}>, pageLinks: array<string, string>, confirmationsNeedPlus: bool, customCss: bool, chrome: array{name: string, settings: Chrome, navigation: list<array{title: string, url: string}>}|null}
     */
    public static function forDocument(Site $site, array $document, bool $editing = false): array
    {
        $ids = self::imageIds($document, $site->chrome['logoId'] ?? null);
        $pages = $site->pages()->oldest('id')->get(['id', 'title', 'slug']);
        $links = [];
        $navigation = [];
        foreach ($pages as $page) {
            $url = route('pages.preview', [$site, $page], absolute: false);
            $links['/'.$page->slug] = $url;
            $navigation[] = ['title' => $page->title, 'url' => $url];
        }

        $selected = $pages->find($site->homepage_page_id);
        $homepage = $selected === null
            ? ($links['/home'] ?? reset($links))
            : $links['/'.$selected->slug];
        if (is_string($homepage)) {
            $links['/'] = $homepage;
        }

        $images = $site->images()->where(function (Builder $query) use ($ids, $editing): void {
            $query->whereIn('id', $ids);
            if ($editing) {
                $query->orWhereNull('archived_at');
            }
        })->orderBy('name')->get(['id', 'name', 'archived_at']);

        return [
            'siteId' => $site->id,
            'stockImages' => $editing && StockImages::enabled(),
            'confirmationsNeedPlus' => Billing::selling() && ! $site->hasPlus(),
            'customCss' => $site->hasPlusFeatures(),
            'pageLinks' => $links,
            'chrome' => $site->chrome === null ? null : [
                'name' => $site->name,
                'settings' => $site->chrome,
                'navigation' => $navigation,
            ],
            'theme' => $site->theme ?? self::DEFAULT_THEME,
            'images' => array_values($images->map(fn ($image) => [
                'id' => $image->id,
                'name' => $image->name,
                'archived' => $image->archived_at !== null,
                'url' => route('site-media.show', [$site, $image], absolute: false),
            ])->all()),
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    public static function imageIds(array $document, ?string $logoId = null): array
    {
        $ids = [$logoId];

        foreach ($document['content'] as $block) {
            $props = $block['props'];
            $ids[] = $props['assetId'] ?? null;

            foreach ($props['items'] ?? [] as $row) {
                $ids[] = $row['assetId'] ?? null;
            }

            if ($block['type'] === 'Columns') {
                $ids = [...$ids, ...self::imageIds(['content' => [...$props['left'], ...$props['right']]])];
            }
        }

        return array_values(array_unique(array_filter($ids, is_string(...))));
    }
}
