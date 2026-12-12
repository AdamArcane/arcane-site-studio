<?php

namespace App\SiteDesign;

use App\Models\Site;
use App\Models\SiteImage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SiteImageStorage
{
    public static function directory(int $ownerId, ?int $siteId = null): string
    {
        return $siteId === null ? "site-media/{$ownerId}" : "site-media/{$ownerId}/{$siteId}";
    }

    public static function path(Site $site, SiteImage $image): string
    {
        return self::directory($site->user_id, $site->id).'/'.$image->id;
    }

    public static function purge(int $ownerId, ?int $siteId = null): void
    {
        try {
            if (Storage::disk('site-media')->deleteDirectory(self::directory($ownerId, $siteId))) {
                return;
            }
        } catch (Throwable) {
            // Record the affected scope without logging customer content.
        }

        Log::warning('Site media cleanup failed.', ['owner_id' => $ownerId, 'site_id' => $siteId]);
    }
}
