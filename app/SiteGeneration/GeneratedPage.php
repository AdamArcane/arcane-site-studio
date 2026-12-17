<?php

namespace App\SiteGeneration;

use App\Models\Site;
use App\Rules\PuckDocument;
use App\SiteDesign\SampleImages;
use App\SiteDesign\StockImages;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class GeneratedPage
{
    /** Layouts the provider may pick, by block type. Anything else falls back to the block's default. */
    public const LAYOUTS = [
        'Hero' => ['centered', 'split', 'image'],
        'Services' => ['cards', 'icons', 'rows'],
        'Text' => ['default', 'centered', 'columns'],
    ];

    /**
     * Blocks that may take a picture. With a site, a stock photo or sample art is
     * added to its media library; without one, image slots stay empty.
     */
    private const IMAGE_BLOCKS = ['Hero', 'ImageText'];

    /**
     * Turn provider output into a Puck document, or throw when it is unusable.
     *
     * @param  array<string, mixed>  $output
     * @param  list<string>  $slugs  Paths a button may point at: the site's pages and this one.
     * @param  int|null  $photoDeadline  Unix time after which no more stock photos are fetched.
     * @return array<string, mixed>
     */
    public static function document(array $output, array $slugs, ?Site $site = null, ?int $photoDeadline = null): array
    {
        $data = Validator::make($output, [
            'sections' => ['required', 'array', 'list', 'min:1', 'max:6'],
            'sections.*' => ['required', 'array:type,heading,body,linkLabel,linkUrl,items,layout,eyebrow,image,imageQuery,secondaryLabel,secondaryUrl'],
            'sections.*.layout' => ['sometimes', 'nullable', 'string', 'max:20'],
            'sections.*.eyebrow' => ['sometimes', 'nullable', 'string', 'max:80'],
            'sections.*.image' => ['sometimes', 'nullable', 'string', 'max:20'],
            'sections.*.imageQuery' => ['sometimes', 'nullable', 'string', 'max:500'],
            'sections.*.secondaryLabel' => ['sometimes', 'nullable', 'string', 'max:80'],
            'sections.*.secondaryUrl' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'sections.*.items' => ['sometimes', 'array', 'list', 'max:16'],
            'sections.*.items.*' => ['required', 'array:title,body'],
            'sections.*.items.*.title' => ['required', 'string', 'max:160'],
            'sections.*.items.*.body' => ['present', 'string', 'max:1600'],
        ])->validate();

        $sections = [];
        foreach ($data['sections'] as $section) {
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

            if ($type === 'Services') {
                $props['items'] = $section['items'] ?? [];
            } elseif ($type === 'Faq') {
                $props['items'] = array_map(fn (array $item) => [
                    'question' => $item['title'],
                    'answer' => $item['body'],
                ], $section['items'] ?? []);
            } elseif (in_array($type, ['ButtonGroup', 'SocialLinks'], true)) {
                $items = [];
                foreach (array_slice($section['items'] ?? [], 0, 8) as $item) {
                    $url = trim($item['body']);
                    if ($type === 'ButtonGroup' && ! self::links($url, $slugs)) {
                        continue;
                    }
                    $items[] = ['label' => $item['title'], 'url' => self::links($url, $slugs) ? $url : null];
                }
                $props = ['id' => $props['id'], 'items' => $items, 'presentation' => ['alignment' => 'center', 'width' => 'narrow']];
                if ($type === 'ButtonGroup') {
                    $props['contentStyle'] = ['buttonGroupLayout' => 'column', 'buttonWidth' => '100%'];
                } else {
                    $props['buttonLayout'] = 'stack';
                }
            }

            $sections[] = ['type' => $type, 'props' => $props];
        }

        $document = ['root' => [], 'content' => $sections];
        $rules = ['document' => [new PuckDocument($site)]];
        // Reject unusable output before adding anything to the media library.
        Validator::make(['document' => $document], $rules)->validate();

        $document['content'] = self::withPictures($sections, $data['sections'], $site, $photoDeadline);
        Validator::make(['document' => $document], $rules)->validate();

        return PuckDocument::forEditor($document);
    }

    /**
     * @param  list<array{type: mixed, props: array<string, mixed>}>  $sections
     * @param  array<int, array<string, mixed>>  $requested  Provider sections, in the same order.
     * @return list<array{type: mixed, props: array<string, mixed>}>
     */
    private static function withPictures(array $sections, array $requested, ?Site $site, ?int $photoDeadline): array
    {
        foreach ($sections as $index => $section) {
            $picture = $site !== null && in_array($section['type'], self::IMAGE_BLOCKS, true)
                ? self::stockPhoto($site, $requested[$index]['imageQuery'] ?? null, $photoDeadline)
                    ?? self::sampleImage($site, $requested[$index]['image'] ?? null)
                : null;

            if ($picture !== null) {
                $sections[$index]['props'] += $picture;
            } elseif (($section['props']['layout'] ?? null) === 'split') {
                // A split Hero needs a picture; without one, centre the copy.
                $sections[$index]['props']['layout'] = 'centered';
            }
        }

        return $sections;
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

    /** @return array{assetId: string, alt: string|null}|null */
    private static function stockPhoto(Site $site, mixed $query, ?int $deadline): ?array
    {
        $query = is_string($query) ? trim(mb_substr($query, 0, 100)) : '';
        if ($query === '' || ! StockImages::enabled() || ($deadline !== null && now()->getTimestamp() >= $deadline)) {
            return null;
        }

        try {
            $photo = StockImages::add($site, $query);
        } catch (Throwable $exception) {
            Log::warning('A stock photo could not be added to a generated page.', ['exception_type' => $exception::class]);

            return null;
        }

        return $photo === null ? null : ['assetId' => $photo['image']->id, 'alt' => $photo['alt'] ?: null];
    }

    /** @return array{assetId: string, alt: null}|null */
    private static function sampleImage(Site $site, mixed $style): ?array
    {
        if (! is_string($style) || ! array_key_exists($style, SampleImages::STYLES)) {
            return null;
        }

        try {
            return ['assetId' => SampleImages::ensure($site, $style)->id, 'alt' => null];
        } catch (Throwable) {
            // The art is a nicety: a page is still useful without it.
            return null;
        }
    }
}
