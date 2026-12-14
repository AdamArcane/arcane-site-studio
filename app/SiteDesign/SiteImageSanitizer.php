<?php

namespace App\SiteDesign;

use GdImage;
use Illuminate\Validation\ValidationException;

/**
 * Re-encodes uploads so camera metadata, including GPS location, is never stored.
 */
class SiteImageSanitizer
{
    public const MAX_EDGE = 2560;

    private const MEMORY_LIMIT = '512M';

    public static function sanitize(string $path, string $mimeType): string
    {
        self::allowDecodingLargeImages();

        $image = match ($mimeType) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };

        if ($image === false) {
            throw ValidationException::withMessages(['image' => 'This image could not be read. Save it as a still JPEG, PNG, or WebP and try again.']);
        }

        // Resize first so that rotating only needs memory for the smaller copy.
        $image = self::orient(self::fit($image), $path, $mimeType);
        imagesavealpha($image, true);

        ob_start();
        $encoded = match ($mimeType) {
            'image/jpeg' => imagejpeg($image, null, 85),
            'image/png' => imagepng($image),
            default => imagewebp($image, null, 85),
        };
        $contents = (string) ob_get_clean();

        if (! $encoded || $contents === '') {
            throw ValidationException::withMessages(['image' => 'The image could not be processed. Please try another file.']);
        }

        return $contents;
    }

    private static function fit(GdImage $image): GdImage
    {
        imagepalettetotruecolor($image);
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = self::MAX_EDGE / max($width, $height);

        if ($scale >= 1) {
            return $image;
        }

        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $resized = imagecreatetruecolor($targetWidth, $targetHeight);
        // Copy transparency as it is instead of blending it onto black.
        imagealphablending($resized, false);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $resized;
    }

    /** Apply the EXIF orientation before the metadata that describes it is dropped. */
    private static function orient(GdImage $image, string $path, string $mimeType): GdImage
    {
        if ($mimeType !== 'image/jpeg') {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        $degrees = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => 270,
            default => 0,
        };
        $rotated = $degrees === 0 ? false : imagerotate($image, $degrees, 0);

        return $rotated === false ? $image : $rotated;
    }

    private static function allowDecodingLargeImages(): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($limit > 0 && $limit < ini_parse_quantity(self::MEMORY_LIMIT)) {
            ini_set('memory_limit', self::MEMORY_LIMIT);
        }
    }
}
