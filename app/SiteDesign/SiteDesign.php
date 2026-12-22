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
        'work-sans', 'outfit', 'montserrat', 'poppins', 'nunito',
        'merriweather', 'eb-garamond', 'libre-baskerville', 'cormorant',
        ...self::HEADING_ONLY_FONTS,
    ];

    /** Display and script faces, too hard to read as body or button text. */
    public const HEADING_ONLY_FONTS = ['oswald', 'bebas-neue', 'caveat'];

    public const RADII = ['sharp', 'soft', 'round'];

    /** Whether every second content section gets a tinted background. */
    public const RHYTHMS = ['plain', 'alternate'];

    /**
     * Bundled font aliases (vite.config.ts) a page needs: the theme's and any
     * chosen on a block. The system stacks need none.
     *
     * @param  array<string, mixed>  $theme
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    public static function fontAliases(array $theme, array $document = []): array
    {
        $fonts = [$theme['headingFont'] ?? null, $theme['bodyFont'] ?? null];
        // Recursive, so blocks inside columns are included.
        array_walk_recursive($document, function (mixed $value, int|string $key) use (&$fonts): void {
            if (in_array($key, ['headingFont', 'bodyFont', 'buttonFont'], true)) {
                $fonts[] = $value;
            }
        });

        return array_values(array_unique(array_filter(
            $fonts,
            fn ($font) => is_string($font) && ! in_array($font, ['serif', 'sans', 'mono'], true) && in_array($font, self::FONTS, true),
        )));
    }

    /**
     * Where the header and footer links come from, for the page settings form.
     *
     * @return array{header: 'pages'|'custom'|'hidden', footer: 'pages'|'custom'}
     */
    public static function menus(Site $site): array
    {
        $chrome = $site->chrome;

        return [
            'header' => ! ($chrome['showNavigation'] ?? true) || ($chrome['headerHidden'] ?? false) ? 'hidden' : (empty($chrome['navigation']) ? 'pages' : 'custom'),
            'footer' => empty($chrome['footerLinks']) ? 'pages' : 'custom',
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array{siteId: int, stockImages: bool, theme: array<string, string>, images: list<array{id: string, name: string, archived: bool, url: string}>, pageLinks: array<string, string>, pages: list<array{title: string, path: string}>, confirmationsNeedPlus: bool, customCss: bool, chrome: array{name: string, settings: Chrome|null, navigation: list<array{title: string, url: string, header: bool, footer: bool}>}}
     */
    public static function forDocument(Site $site, array $document, bool $editing = false): array
    {
        $ids = self::imageIds($document, $site->chrome['logoId'] ?? null);
        $pages = $site->pages()->oldest('id')->get(['id', 'title', 'slug', 'show_in_header', 'show_in_footer']);
        $links = [];
        $options = [];
        $navigation = [];
        foreach ($pages as $page) {
            $url = route('pages.preview', [$site, $page], absolute: false);
            $links['/'.$page->slug] = $url;
            $options[] = ['title' => $page->title, 'path' => '/'.$page->slug];
            $navigation[] = ['title' => $page->title, 'url' => $url, 'header' => $page->show_in_header, 'footer' => $page->show_in_footer];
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
            'pages' => $options,
            // Sent without saved settings too: the live website still has a header.
            'chrome' => [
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
            $ids[] = $props['presentation']['container']['backgroundImage'] ?? null;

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
