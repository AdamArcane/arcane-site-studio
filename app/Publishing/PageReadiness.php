<?php

namespace App\Publishing;

use App\Models\Page;
use App\Models\Site;
use App\Rules\PuckDocument;
use App\SiteDesign\PageTemplates;
use App\SiteDesign\SampleImages;
use Illuminate\Database\Eloquent\Collection;

/**
 * Things a visitor would notice as unfinished. They are advice for the owner and
 * never block publishing. Only blocks that would be published are checked.
 *
 * @phpstan-type Issue array{blockId: string|null, message: string}
 */
class PageReadiness
{
    private const BLOCK_NAMES = [
        'Hero' => 'Hero', 'Text' => 'Rich text', 'ImageText' => 'Image and text', 'Services' => 'Services',
        'Gallery' => 'Gallery', 'Testimonials' => 'Testimonials', 'Faq' => 'FAQ', 'BusinessInfo' => 'Contact details',
        'Pricing' => 'Pricing', 'Team' => 'Team', 'ContactForm' => 'Contact form', 'CallToAction' => 'Call to action',
        'Image' => 'Image', 'ButtonGroup' => 'Button group', 'SocialLinks' => 'Social links',
        'ClickToCall' => 'Click to call', 'Video' => 'Video', 'Booking' => 'Calendly', 'Map' => 'Map', 'Columns' => 'Two columns',
    ];

    /**
     * @param  Collection<int, Page>  $pages
     * @return array<int, list<Issue>> Issues keyed by page ID.
     */
    public static function forPages(Site $site, Collection $pages): array
    {
        $paths = ['/' => true];
        foreach ($site->pages()->pluck('slug') as $slug) {
            $paths['/'.$slug] = true;
        }
        $samples = array_flip($site->images()->whereIn('name', SampleImages::STYLES)->pluck('id')->all());
        $guidance = array_flip(PageTemplates::guidance());

        $result = [];
        foreach ($pages as $page) {
            $issues = [];
            foreach (PuckDocument::forPublication($page->content)['content'] as $block) {
                self::block($block, $guidance, $samples, $paths, $issues);
            }
            if (blank($page->seo_description)) {
                $issues[] = ['blockId' => null, 'message' => 'Add a search description in this page’s settings, on the Pages list.'];
            }
            $result[$page->id] = $issues;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $block
     * @param  array<string, int>  $guidance
     * @param  array<string, int>  $samples
     * @param  array<string, bool>  $paths
     * @param  list<Issue>  $issues
     */
    private static function block(array $block, array $guidance, array $samples, array $paths, array &$issues): void
    {
        $type = $block['type'];
        $props = $block['props'];
        if ($type === 'Columns') {
            foreach ([...$props['left'], ...$props['right']] as $child) {
                self::block($child, $guidance, $samples, $paths, $issues);
            }

            return;
        }

        $name = self::BLOCK_NAMES[$type] ?? $type;
        $add = function (string $message) use (&$issues, $props, $name): void {
            $issues[] = ['blockId' => $props['id'], 'message' => "{$name}: {$message}"];
        };
        $rows = $props['items'] ?? [];
        $entries = [$props, ...$rows];

        foreach ($entries as $entry) {
            foreach (['title', 'body', 'bodyHtml', 'answer'] as $key) {
                $text = $entry[$key] ?? null;
                if (is_string($text) && isset($guidance[trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5))])) {
                    $add('replace the example text with your own.');
                    break 2;
                }
            }
        }

        foreach ($entries as $entry) {
            if (isset($samples[$entry['assetId'] ?? ''])) {
                $add('swap the sample artwork for your own photo.');
                break;
            }
        }

        if ($type === 'Gallery' && $rows === []) {
            $add('add photos or remove this block.');
        }
        if ($type === 'Image' && blank($props['assetId'] ?? null)) {
            $add('choose a picture or remove this block.');
        }
        if ($type === 'SocialLinks' && array_filter($rows, fn (array $row) => filled($row['url'] ?? null)) === []) {
            $add('add your profile links. Nothing shows until you do.');
        }

        foreach ($entries as $entry) {
            foreach (['url', 'linkUrl', 'secondaryUrl'] as $key) {
                $link = $entry[$key] ?? null;
                if (is_string($link) && str_starts_with($link, '/') && ! isset($paths[explode('#', $link)[0]])) {
                    $add("a link points to {$link}, which is not a page on this website.");
                    break 2;
                }
            }
        }
    }
}
