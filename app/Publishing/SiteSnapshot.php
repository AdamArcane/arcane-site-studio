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
        return hash('sha256', json_encode([$site->name, $site->theme, $site->chrome, $site->custom_css], JSON_THROW_ON_ERROR));
    }

    /** @param Collection<int, Page> $pages */
    public static function fingerprint(Site $site, Collection $pages): string
    {
        return hash('sha256', json_encode([
            $site->name,
            $site->theme ?? SiteDesign::DEFAULT_THEME,
            $site->chrome,
            $site->custom_css,
            $site->homepage_page_id,
            $pages->map(fn (Page $page) => $page->only('id', 'slug', 'title', 'draft_version', 'seo_title', 'seo_description'))->all(),
        ], JSON_THROW_ON_ERROR));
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
            'css' => $site->custom_css,
            'homepage' => $homepage->slug,
            'pages' => $publicPages,
            'images' => self::images($site, self::imageIds($publicPages, $site->chrome['logoId'] ?? null)),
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

        $visibleIds = self::imageIds($snapshot['pages'], $snapshot['chrome']['logoId'] ?? null);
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
            array_flip(self::imageIds($snapshot['pages'], $snapshot['chrome']['logoId'] ?? null)),
        );

        return $snapshot;
    }

    /**
     * @param  Snapshot  $snapshot
     * @return Snapshot
     */
    public static function replaceSettings(Site $site, array $snapshot): array
    {
        $logo = $site->chrome['logoId'] ?? null;
        $images = self::images($site, $logo === null ? [] : [$logo]);
        $snapshot['name'] = $site->name;
        $snapshot['theme'] = $site->theme ?? SiteDesign::DEFAULT_THEME;
        $snapshot['chrome'] = $site->chrome;
        $snapshot['css'] = $site->custom_css;
        $snapshot['images'] = array_intersect_key(
            $images + $snapshot['images'],
            array_flip(self::imageIds($snapshot['pages'], $logo)),
        );

        return $snapshot;
    }

    /**
     * @param  list<PublishedPage>  $pages
     * @return list<string>
     */
    private static function imageIds(array $pages, ?string $logo): array
    {
        return array_values(collect($pages)->flatMap(fn (array $page) => SiteDesign::imageIds($page['document'], $logo))
            ->unique()->all());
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
