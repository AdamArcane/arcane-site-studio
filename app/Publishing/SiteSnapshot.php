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

/** @phpstan-import-type Snapshot from SitePublication */
class SiteSnapshot
{
    /** @param Collection<int, Page> $pages */
    public static function fingerprint(Site $site, Collection $pages): string
    {
        return hash('sha256', json_encode([
            $site->name,
            $site->theme ?? SiteDesign::DEFAULT_THEME,
            $site->chrome,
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

        $publicPages = $pages->map(fn (Page $page) => [
            'title' => $page->title,
            'slug' => $page->slug,
            'seo_title' => $page->seo_title,
            'seo_description' => $page->seo_description,
            'document' => PuckDocument::forPublication($page->content),
        ]);
        $imageIds = $publicPages->flatMap(fn (array $page) => SiteDesign::imageIds($page['document']));
        if ($site->chrome['logoId'] ?? null) {
            $imageIds->push($site->chrome['logoId']);
        }

        $imageIds = $imageIds->unique();
        $images = $site->images()->whereIn('id', $imageIds)->get();
        if ($images->count() !== $imageIds->count()) {
            throw ValidationException::withMessages(['source' => 'A page uses an unavailable image. Update the draft before publishing.']);
        }

        $disk = Storage::disk('site-media');
        foreach ($images as $image) {
            if (! $disk->exists(SiteImageStorage::path($site, $image->id))) {
                throw ValidationException::withMessages(['source' => 'A page uses an unavailable image. Update the draft before publishing.']);
            }
        }

        return [
            'name' => $site->name,
            'theme' => $site->theme ?? SiteDesign::DEFAULT_THEME,
            'chrome' => $site->chrome,
            'homepage' => $homepage->slug,
            'pages' => array_values($publicPages->all()),
            'images' => $images->pluck('mime_type', 'id')->all(),
        ];
    }
}
