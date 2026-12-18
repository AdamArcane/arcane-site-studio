<?php

namespace App\Publishing;

use App\Models\Page;
use App\Models\Site;
use App\Models\SitePublication;
use App\Rules\PuckDocument;
use App\SiteDesign\SiteDesign;
use App\SiteDesign\SiteImageStorage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-import-type Snapshot from SitePublication
 * @phpstan-import-type Chrome from Site
 * @phpstan-import-type Seo from Site
 * @phpstan-import-type PublishedPage from SitePublication
 */
class SiteSnapshot
{
    /** @param Snapshot|null $live */
    public static function preferredHomepageId(Site $site, ?array $live): ?int
    {
        if ($site->homepage_page_id !== null) {
            return $site->homepage_page_id;
        }

        foreach ($live['pages'] ?? [] as $page) {
            if ($page['slug'] === $live['homepage']) {
                $pages = $site->pages();

                return (isset($page['id']) ? $pages->whereKey($page['id']) : $pages->where('slug', $page['slug']))
                    ->first(['id'])?->id;
            }
        }

        return null;
    }

    public static function settingsFingerprint(Site $site): string
    {
        return hash('sha256', json_encode([$site->name, $site->theme, $site->chrome, $site->seo, $site->custom_css], JSON_THROW_ON_ERROR));
    }

    /** @param Collection<int, Page> $pages */
    public static function fingerprint(Site $site, Collection $pages): string
    {
        return hash('sha256', json_encode([
            $site->name,
            $site->theme ?? SiteDesign::DEFAULT_THEME,
            $site->chrome,
            $site->seo,
            $site->custom_css,
            $site->homepage_page_id,
            $pages->map(fn (Page $page) => $page->only('id', 'slug', 'title', 'draft_version', 'seo_title', 'seo_description', 'show_in_header', 'show_in_footer'))->all(),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * What publishing the whole website would change for visitors.
     *
     * @param  Snapshot  $live
     * @param  Collection<int, Page>  $pages
     * @return list<string>
     */
    public static function changes(Site $site, array $live, Collection $pages, ?int $homepageId): array
    {
        $changes = [];
        $matched = [];
        foreach ($pages as $page) {
            $index = self::pageIndex($live, $page);
            if ($index === null) {
                $changes[] = "New page: {$page->title}";

                continue;
            }

            $matched[] = $index;
            if (self::comparable(self::page($page)) !== self::comparable($live['pages'][$index])) {
                $changes[] = "Updated page: {$page->title}";
            }
        }

        foreach (array_diff_key($live['pages'], array_flip($matched)) as $entry) {
            $changes[] = "Removed page: {$entry['title']}";
        }

        $homepage = $pages->find($homepageId);
        $index = $homepage === null ? null : self::pageIndex($live, $homepage);
        if ($homepage !== null && ($index === null || $live['pages'][$index]['slug'] !== $live['homepage'])) {
            $changes[] = "Homepage: {$homepage->title}";
        }

        $settings = [
            'Website name' => [$live['name'], $site->name],
            'Theme' => [$live['theme'], $site->theme ?? SiteDesign::DEFAULT_THEME],
            'Header and footer' => [$live['chrome'] ?? null, $site->chrome],
            'Search and sharing' => [$live['seo'] ?? null, $site->seo],
            'Custom CSS' => [$live['css'] ?? null, $site->custom_css],
        ];
        foreach ($settings as $label => [$before, $after]) {
            if (self::comparable($before) !== self::comparable($after)) {
                $changes[] = $label;
            }
        }

        return $changes;
    }

    /** Ignores key order and draft numbering, which visitors never see. */
    private static function comparable(mixed $value): mixed
    {
        if (is_array($value) && array_key_exists('document', $value)) {
            $value = [
                'title' => $value['title'],
                'slug' => $value['slug'],
                'seo_title' => $value['seo_title'] ?? null,
                'seo_description' => $value['seo_description'] ?? null,
                'show_in_header' => $value['show_in_header'] ?? true,
                'show_in_footer' => $value['show_in_footer'] ?? false,
                'document' => $value['document'],
            ];
        }

        $sort = function (mixed $item) use (&$sort): mixed {
            if (! is_array($item)) {
                return $item;
            }
            ksort($item);

            return array_map($sort, $item);
        };

        return $sort(json_decode(json_encode($value, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * @param  Collection<int, Page>  $pages
     * @return Snapshot
     */
    public static function capture(Site $site, Collection $pages, int $homepageId): array
    {
        $homepage = $pages->find($homepageId);
        if ($homepage === null) {
            throw ValidationException::withMessages(['homepage' => 'Choose a page on this website as the homepage.']);
        }

        $publicPages = array_values($pages->map(self::page(...))->all());

        return [
            'name' => $site->name,
            'theme' => $site->theme ?? SiteDesign::DEFAULT_THEME,
            'chrome' => $site->chrome,
            'seo' => $site->seo,
            'css' => $site->custom_css,
            'homepage' => $homepage->slug,
            'pages' => $publicPages,
            'images' => self::images($site, self::imageIds($publicPages, self::settingsImageIds($site->chrome, $site->seo))),
        ];
    }

    /** @return PublishedPage */
    public static function page(Page $page): array
    {
        return [
            'id' => $page->id,
            'draft_version' => $page->draft_version,
            'title' => $page->title,
            'slug' => $page->slug,
            'seo_title' => $page->seo_title,
            'seo_description' => $page->seo_description,
            'show_in_header' => $page->show_in_header,
            'show_in_footer' => $page->show_in_footer,
            'document' => PuckDocument::forPublication($page->content),
        ];
    }

    /** @param Snapshot $snapshot */
    public static function pageIndex(array $snapshot, Page $page): ?int
    {
        $legacyIndex = null;
        foreach ($snapshot['pages'] as $index => $entry) {
            if (($entry['id'] ?? null) === $page->id) {
                return $index;
            }
            // Prefer a known ID when a rename targets a legacy page's path.
            if (! isset($entry['id']) && $entry['slug'] === $page->slug) {
                $legacyIndex = $index;
            }
        }

        return $legacyIndex;
    }

    /**
     * @param  Snapshot  $snapshot
     * @return Snapshot
     */
    public static function replacePage(Site $site, array $snapshot, Page $page): array
    {
        $index = self::pageIndex($snapshot, $page);
        foreach ($snapshot['pages'] as $i => $entry) {
            if ($i !== $index && $entry['slug'] === $page->slug) {
                throw ValidationException::withMessages(['publication' => 'That URL is in use on the live website. Choose a different page URL or review the website in Publishing.']);
            }
        }

        $entry = self::page($page);
        $images = self::images($site, SiteDesign::imageIds($entry['document']));
        if ($index === null) {
            $snapshot['pages'][] = $entry;
        } else {
            if ($snapshot['homepage'] === $snapshot['pages'][$index]['slug']) {
                $snapshot['homepage'] = $entry['slug'];
            }
            $snapshot['pages'][$index] = $entry;
        }

        $visibleIds = self::imageIds($snapshot['pages'], self::settingsImageIds($snapshot['chrome'] ?? null, $snapshot['seo'] ?? null));
        $snapshot['images'] = array_intersect_key($images + $snapshot['images'], array_flip($visibleIds));

        return $snapshot;
    }

    /**
     * @param  Snapshot  $snapshot
     * @return Snapshot
     */
    public static function removePage(array $snapshot, int $index): array
    {
        unset($snapshot['pages'][$index]);
        $snapshot['pages'] = array_values($snapshot['pages']);
        $snapshot['images'] = array_intersect_key(
            $snapshot['images'],
            array_flip(self::imageIds($snapshot['pages'], self::settingsImageIds($snapshot['chrome'] ?? null, $snapshot['seo'] ?? null))),
        );

        return $snapshot;
    }

    /**
     * @param  Snapshot  $snapshot
     * @return Snapshot
     */
    public static function replaceSettings(Site $site, array $snapshot): array
    {
        $settingsImages = self::settingsImageIds($site->chrome, $site->seo);
        $images = self::images($site, $settingsImages);
        $snapshot['name'] = $site->name;
        $snapshot['theme'] = $site->theme ?? SiteDesign::DEFAULT_THEME;
        $snapshot['chrome'] = $site->chrome;
        $snapshot['seo'] = $site->seo;
        $snapshot['css'] = $site->custom_css;
        $snapshot['images'] = array_intersect_key(
            $images + $snapshot['images'],
            array_flip(self::imageIds($snapshot['pages'], $settingsImages)),
        );

        return $snapshot;
    }

    /**
     * Images that settings show on every page or in search results and shares.
     *
     * @param  Chrome|null  $chrome
     * @param  Seo|null  $seo
     * @return list<string>
     */
    public static function settingsImageIds(?array $chrome, ?array $seo): array
    {
        return array_values(array_unique(array_filter(
            [$chrome['logoId'] ?? null, $seo['faviconId'] ?? null, $seo['shareImageId'] ?? null],
            is_string(...),
        )));
    }

    /**
     * @param  list<PublishedPage>  $pages
     * @param  list<string>  $settingsImages
     * @return list<string>
     */
    private static function imageIds(array $pages, array $settingsImages): array
    {
        return array_values(collect($pages)->flatMap(fn (array $page) => SiteDesign::imageIds($page['document']))
            ->merge($settingsImages)->unique()->all());
    }

    /**
     * @param  list<string>  $imageIds
     * @return array<string, string>
     */
    private static function images(Site $site, array $imageIds): array
    {
        $images = $site->images()->whereIn('id', $imageIds)->get();
        if ($images->count() !== count($imageIds)) {
            throw ValidationException::withMessages(['source' => 'A page uses an unavailable image. Update the draft before publishing.']);
        }

        $disk = Storage::disk('site-media');
        foreach ($images as $image) {
            if (! $disk->exists(SiteImageStorage::path($site, $image->id))) {
                throw ValidationException::withMessages(['source' => 'A page uses an unavailable image. Update the draft before publishing.']);
            }
        }

        return $images->pluck('mime_type', 'id')->all();
    }
}
