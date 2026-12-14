<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\SiteImage;
use App\SiteDesign\SiteImageSanitizer;
use App\SiteDesign\SiteImageStorage;
use App\SiteDesign\SiteImageUsage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SiteImageController extends Controller
{
    public function index(Request $request, Site $site): Response|RedirectResponse
    {
        Gate::authorize('view', $site);

        $archived = $request->boolean('archived');
        $images = $site->images()->when(
            $archived,
            fn ($query) => $query->whereNotNull('archived_at'),
            fn ($query) => $query->whereNull('archived_at'),
        );

        $page = $images->latest('id')->paginate(24, ['id', 'name'])->withQueryString();
        if ($page->isEmpty() && $page->currentPage() > 1) {
            return redirect($page->url($page->lastPage()));
        }

        return Inertia::render('sites/media', [
            'site' => $site->only('id', 'name'),
            'archived' => $archived,
            'images' => $page,
        ]);
    }

    public function store(Request $request, Site $site): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $site);
        $request->validate([
            'image' => ['required', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120', 'dimensions:max_width=8192,max_height=8192'],
        ]);

        $file = $request->file('image');
        $mimeType = (string) $file->getMimeType();
        $contents = SiteImageSanitizer::sanitize($file->getRealPath(), $mimeType);
        $disk = Storage::disk('site-media');
        $path = null;

        try {
            $image = DB::transaction(function () use ($site, $file, $mimeType, $contents, $disk, &$path): SiteImage {
                $current = Site::query()->lockForUpdate()->findOrFail($site->id);
                $image = $current->images()->create([
                    'name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime_type' => $mimeType,
                ]);
                $path = SiteImageStorage::path($current, $image->id);

                if ($disk->put($path, $contents) === false) {
                    throw new RuntimeException('The image could not be stored.');
                }

                return $image;
            });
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

        if ($request->expectsJson()) {
            return response()->json([
                'id' => $image->id,
                'name' => $image->name,
                'archived' => false,
                'url' => route('site-media.show', [$site, $image], absolute: false),
            ], 201);
        }

        return to_route('site-media.index', $site);
    }

    public function show(Site $site, SiteImage $image): StreamedResponse
    {
        Gate::authorize('view', $site);
        $disk = Storage::disk('site-media');
        $path = SiteImageStorage::path($site, $image->id);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $image->id, [
            'Content-Type' => $image->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function update(Request $request, Site $site, SiteImage $image): RedirectResponse
    {
        Gate::authorize('update', $site);
        $input = $request->validate(['archived' => ['required', 'boolean']]);

        $image->archived_at = $input['archived'] ? now() : null;
        $image->save();

        return to_route('site-media.index', ['site' => $site, 'archived' => $input['archived'] ? null : 1]);
    }

    public function destroy(Site $site, SiteImage $image): RedirectResponse
    {
        Gate::authorize('update', $site);

        $path = DB::transaction(function () use ($site, $image): string {
            $current = Site::query()->lockForUpdate()->findOrFail($site->id);
            $uses = SiteImageUsage::of($current, $image->id);
            if ($uses !== []) {
                throw ValidationException::withMessages(['image' => 'Still used by '.implode(', ', $uses).'. Remove it there first.']);
            }

            $image->delete();

            return SiteImageStorage::path($current, $image->id);
        }, 3);

        try {
            $deleted = Storage::disk('site-media')->delete($path);
        } catch (Throwable) {
            $deleted = false;
        }
        if (! $deleted) {
            Log::warning('Site image cleanup failed.', ['site_id' => $site->id, 'image_id' => $image->id]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Image deleted.']);

        return back(fallback: route('site-media.index', $site));
    }
}
