<?php

namespace App\SiteDesign;

use App\Models\Site;
use App\Rules\PuckDocument;

/** Where an image is still shown, so deleting it cannot leave a gap. */
class SiteImageUsage
{
    /** @return list<string> */
    public static function of(Site $site, string $imageId): array
    {
        $uses = [];
        if (($site->chrome['logoId'] ?? null) === $imageId) {
            $uses[] = 'the header logo';
        }
        if (($site->seo['faviconId'] ?? null) === $imageId) {
            $uses[] = 'the favicon';
        }
        if (($site->seo['shareImageId'] ?? null) === $imageId) {
            $uses[] = 'the default share image';
        }

        // Archived pages count: restoring one must bring its images back too.
        foreach ($site->pages()->withTrashed()->oldest('id')->get(['id', 'title', 'content', 'archived_at']) as $page) {
            if (in_array($imageId, SiteDesign::imageIds(PuckDocument::forEditor($page->content)), true)) {
                $uses[] = ($page->trashed() ? 'the archived page' : 'the page')." “{$page->title}”";
            }
        }

        $live = $site->publications()->find($site->live_publication_id);
        if (isset($live?->snapshot['images'][$imageId])) {
            $uses[] = 'the live website';
        }

        return $uses;
    }
}
