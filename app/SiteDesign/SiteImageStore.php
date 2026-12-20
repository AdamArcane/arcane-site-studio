<?php

namespace App\SiteDesign;

use App\Billing\AccountPlan;
use App\Models\Site;
use App\Models\SiteImage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/** Saves already sanitized image bytes to a website's private media library. */
class SiteImageStore
{
    /** @throws ValidationException */
    public static function add(Site $site, string $name, string $mimeType, string $contents): SiteImage
    {
        $disk = Storage::disk('site-media');
        $path = null;

        try {
            return DB::transaction(function () use ($site, $name, $mimeType, $contents, $disk, &$path): SiteImage {
                if (AccountPlan::enabled()) {
                    User::query()->lockForUpdate()->findOrFail($site->user_id);
                }
                $current = Site::query()->lockForUpdate()->findOrFail($site->id);
                if (! SiteImageQuota::allows($current, strlen($contents))) {
                    throw new StorageFullException;
                }
                $image = $current->images()->create([
                    'name' => mb_substr($name, 0, 255),
                    'mime_type' => $mimeType,
                    'bytes' => strlen($contents),
                ]);
                $path = SiteImageStorage::path($current, $image->id);

                if ($disk->put($path, $contents) === false) {
                    throw new RuntimeException('The image could not be stored.');
                }

                return $image;
            });
        } catch (StorageFullException) {
            throw ValidationException::withMessages(['image' => (AccountPlan::enabled() ? 'Your account has used all of its image storage. Delete images you no longer need' : 'This website has used all of its image storage. Delete images you no longer need').($site->hasPlusFeatures() ? '.' : ', or upgrade to Plus for more space.')]);
        } catch (Throwable $exception) {
            if ($path === null) {
                throw $exception;
            }

            try {
                $disk->delete($path);
            } catch (Throwable) {
                // The protected route requires a committed image record.
            }

            throw ValidationException::withMessages(['image' => 'The image could not be saved. Please try again.']);
        }
    }
}
