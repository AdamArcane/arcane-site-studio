<?php

namespace App\SiteDesign;

use App\Models\Site;
use App\Models\SiteImage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Searches Pexels and copies a chosen photo into a website's own media library.
 * The operator supplies the API key; without one the feature is simply off.
 * Only photo IDs come from the browser, and downloads are limited to Pexels' image host.
 */
class StockImages
{
    public const PER_PAGE = 18;

    private const API = 'https://api.pexels.com/v1';

    private const IMAGE_HOST = 'images.pexels.com';

    public static function enabled(): bool
    {
        return is_string(config('services.pexels.key')) && config('services.pexels.key') !== '';
    }

    /**
     * @return array{photos: list<array{id: int, alt: string, photographer: string, thumbnail: string, width: int, height: int}>, hasMore: bool}
     *
     * @throws ValidationException
     */
    public static function search(string $query, int $page = 1, ?string $orientation = null): array
    {
        $response = self::request()->get(self::API.'/search', [
            'query' => $query,
            'page' => max(1, $page),
            'per_page' => self::PER_PAGE,
            ...($orientation === null ? [] : ['orientation' => $orientation]),
        ]);

        if (! $response->successful()) {
            throw self::unavailable();
        }

        $photos = [];
        foreach ((array) $response->json('photos', []) as $photo) {
            if (! is_array($photo) || ! is_int($photo['id'] ?? null) || ! is_string($photo['src']['medium'] ?? null) || ! self::isImageUrl($photo['src']['medium'])) {
                continue;
            }

            $photos[] = [
                'id' => $photo['id'],
                'alt' => mb_substr((string) ($photo['alt'] ?? ''), 0, 200),
                'photographer' => mb_substr((string) ($photo['photographer'] ?? ''), 0, 100),
                'thumbnail' => $photo['src']['medium'],
                'width' => (int) ($photo['width'] ?? 0),
                'height' => (int) ($photo['height'] ?? 0),
            ];
        }

        return ['photos' => $photos, 'hasMore' => is_string($response->json('next_page'))];
    }

    /** @throws ValidationException */
    public static function import(Site $site, int $photoId): SiteImage
    {
        $response = self::request()->get(self::API.'/photos/'.$photoId);
        if ($response->notFound()) {
            throw ValidationException::withMessages(['photo' => 'That photo is no longer available.']);
        }
        if (! $response->successful()) {
            throw self::unavailable();
        }

        $source = $response->json('src.large2x') ?? $response->json('src.large');
        if (! is_string($source) || ! self::isImageUrl($source)) {
            throw self::unavailable();
        }

        try {
            $download = Http::timeout(20)->withoutRedirecting()->get($source);
        } catch (ConnectionException) {
            throw self::unavailable();
        }

        $contents = $download->successful() ? $download->body() : '';
        if ($contents === '' || strlen($contents) > 15 * 1024 * 1024) {
            throw self::unavailable();
        }

        $path = tempnam(sys_get_temp_dir(), 'stock');
        try {
            file_put_contents($path, $contents);
            $mimeType = (string) mime_content_type($path);
            if (! in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw self::unavailable();
            }
            $sanitized = SiteImageSanitizer::sanitize($path, $mimeType);
        } finally {
            @unlink($path);
        }

        $photographer = trim((string) $response->json('photographer'));
        $name = 'Photo'.($photographer !== '' ? ' by '.$photographer : '').' '.self::reference($photoId);

        return SiteImageStore::add($site, $name, $mimeType, $sanitized);
    }

    /**
     * Copy the best landscape match the website's library does not already hold,
     * so pages do not repeat a photo or bring back one the owner archived.
     *
     * @return array{image: SiteImage, alt: string}|null
     *
     * @throws ValidationException
     */
    public static function add(Site $site, string $query): ?array
    {
        foreach (self::search($query, orientation: 'landscape')['photos'] as $photo) {
            if (! $site->images()->where('name', 'like', '%'.self::reference($photo['id']))->exists()) {
                return ['image' => self::import($site, $photo['id']), 'alt' => $photo['alt']];
            }
        }

        return null;
    }

    /**
     * A photo for a block the AI is filling. Null when there is no query, key,
     * time, or match, or Pexels fails: a picture is never worth losing the work.
     *
     * @param  int|null  $deadline  Unix time after which nothing more is fetched.
     * @return array{assetId: string, alt: string|null}|null
     */
    public static function pictureFor(Site $site, mixed $query, ?int $deadline): ?array
    {
        $query = is_string($query) ? trim(mb_substr($query, 0, 100)) : '';
        if ($query === '' || ! self::enabled() || ($deadline !== null && now()->getTimestamp() >= $deadline)) {
            return null;
        }

        try {
            $photo = self::add($site, $query);
        } catch (Throwable $exception) {
            Log::warning('A stock photo could not be added for the AI.', ['exception_type' => $exception::class]);

            return null;
        }

        return $photo === null ? null : ['assetId' => $photo['image']->id, 'alt' => $photo['alt'] ?: null];
    }

    /** Ends a library image's name, identifying which Pexels photo it copies. */
    private static function reference(int $photoId): string
    {
        return '(Pexels '.$photoId.')';
    }

    private static function request(): PendingRequest
    {
        if (! self::enabled()) {
            throw new RuntimeException('Stock images are not configured.');
        }

        return Http::withHeaders(['Authorization' => (string) config('services.pexels.key')])
            ->acceptJson()->timeout(10)->retry(1, 200, throw: false);
    }

    private static function isImageUrl(string $url): bool
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? null) === 'https' && ($parts['host'] ?? null) === self::IMAGE_HOST;
    }

    private static function unavailable(): ValidationException
    {
        return ValidationException::withMessages(['photo' => 'Stock photos are unavailable right now. Please try again.']);
    }
}
