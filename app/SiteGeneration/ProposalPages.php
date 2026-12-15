<?php

namespace App\SiteGeneration;

use App\Models\Site;
use App\Rules\PuckDocument;
use App\SiteDesign\SampleImages;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ProposalPages
{
    /** Layouts the provider may pick, by block type. Anything else falls back to the block's default. */
    public const LAYOUTS = [
        'Hero' => ['centered', 'split', 'image'],
        'Services' => ['cards', 'icons', 'rows'],
        'Text' => ['default', 'centered', 'columns'],
    ];

    /**
     * Blocks that may take sample art. With a site, art is added to its media
     * library; without one, image slots stay empty.
     */
    private const IMAGE_BLOCKS = ['Hero', 'ImageText'];

    /**
     * @param  array<string, mixed>  $output
     * @return list<array{title: string, slug: string, document: array<string, mixed>}>
     */
    public static function fromProvider(array $output, ?Site $site = null): array
    {
        $data = Validator::make($output, [
            'pages' => ['required', 'array', 'list', 'min:2', 'max:5'],
            'pages.*' => ['required', 'array:title,slug,sections'],
            'pages.*.title' => ['required', 'string', 'max:120'],
            'pages.*.slug' => ['required', 'string', 'max:120', 'distinct:strict', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'],
            'pages.*.sections' => ['required', 'array', 'list', 'max:6'],
            'pages.*.sections.*' => ['required', 'array:type,heading,body,linkLabel,linkUrl,items,layout,eyebrow,image,secondaryLabel,secondaryUrl'],
            'pages.*.sections.*.layout' => ['sometimes', 'nullable', 'string', 'max:20'],
            'pages.*.sections.*.eyebrow' => ['sometimes', 'nullable', 'string', 'max:80'],
            'pages.*.sections.*.image' => ['sometimes', 'nullable', 'string', 'max:20'],
            'pages.*.sections.*.secondaryLabel' => ['sometimes', 'nullable', 'string', 'max:80'],
            'pages.*.sections.*.secondaryUrl' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'pages.*.sections.*.items' => ['sometimes', 'array', 'list', 'max:16'],
            'pages.*.sections.*.items.*' => ['required', 'array:title,body'],
            'pages.*.sections.*.items.*.title' => ['required', 'string', 'max:160'],
            'pages.*.sections.*.items.*.body' => ['required', 'string', 'max:1600'],
        ])->validate();

        $slugs = array_column($data['pages'], 'slug');
        $pages = [];
        foreach ($data['pages'] as $page) {
            $sections = [];
            foreach ($page['sections'] as $section) {
                $type = $section['type'] ?? null;
                $props = [
                    'id' => (string) Str::uuid(),
                    'heading' => $section['heading'] ?? null,
                    'body' => $section['body'] ?? null,
                ];

                if ($type === 'CallToAction') {
                    $props['linkLabel'] = $section['linkLabel'] ?? null;
                    $props['linkUrl'] = $section['linkUrl'] ?? null;
                }

                $layout = $section['layout'] ?? null;
                if (is_string($layout) && in_array($layout, self::LAYOUTS[$type] ?? [], true)) {
                    $props['layout'] = $layout;
                }

                if ($type === 'Hero') {
                    $props += self::heroExtras($section, $slugs);
                }

                if (in_array($type, self::IMAGE_BLOCKS, true) && $site !== null) {
                    $assetId = self::sampleImage($site, $section['image'] ?? null);
                    if ($assetId !== null) {
                        $props['assetId'] = $assetId;
                        $props['alt'] = null;
                    } elseif (($props['layout'] ?? null) === 'split') {
                        // A split Hero needs a picture; without one, centre the copy.
                        $props['layout'] = 'centered';
                    }
                } elseif (($props['layout'] ?? null) === 'split') {
                    $props['layout'] = 'centered';
                }

                if ($type === 'Services') {
                    $props['items'] = $section['items'] ?? [];
                } elseif ($type === 'Faq') {
                    $props['items'] = array_map(fn (array $item) => [
                        'question' => $item['title'],
                        'answer' => $item['body'],
                    ], $section['items'] ?? []);
                }

                $sections[] = ['type' => $type, 'props' => $props];
            }

            $document = ['root' => [], 'content' => $sections];
            Validator::make(['document' => $document], ['document' => [new PuckDocument($site)]])->validate();
            $pages[] = [
                'title' => trim($page['title']),
                'slug' => $page['slug'],
                'document' => PuckDocument::forEditor($document),
            ];
        }

        if (! in_array('home', array_column($pages, 'slug'), true)) {
            throw new RuntimeException('The proposal is missing a Home page.');
        }

        return $pages;
    }

    /**
     * An eyebrow and up to two buttons, keeping only links that go somewhere real.
     *
     * @param  array<string, mixed>  $section
     * @param  list<string>  $slugs
     * @return array<string, string>
     */
    private static function heroExtras(array $section, array $slugs): array
    {
        $extras = [];
        if (is_string($section['eyebrow'] ?? null) && trim($section['eyebrow']) !== '') {
            $extras['eyebrow'] = trim($section['eyebrow']);
        }

        foreach ([['linkLabel', 'linkUrl'], ['secondaryLabel', 'secondaryUrl']] as [$label, $url]) {
            $text = $section[$label] ?? null;
            $target = $section[$url] ?? null;
            if (is_string($text) && trim($text) !== '' && is_string($target) && self::links($target, $slugs)) {
                $extras[$label] = trim($text);
                $extras[$url] = $target;
            }
        }

        return $extras;
    }

    /** @param list<string> $slugs */
    private static function links(string $url, array $slugs): bool
    {
        if (str_starts_with($url, 'https://')) {
            return true;
        }

        return str_starts_with($url, '/') && in_array(trim($url, '/'), ['', ...$slugs], true);
    }

    private static function sampleImage(Site $site, mixed $style): ?string
    {
        if (! is_string($style) || ! array_key_exists($style, SampleImages::STYLES)) {
            return null;
        }

        try {
            return SampleImages::ensure($site, $style)->id;
        } catch (Throwable) {
            // The art is a nicety: a proposal is still useful without it.
            return null;
        }
    }
}
