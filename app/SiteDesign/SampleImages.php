<?php

namespace App\SiteDesign;

use App\Models\Site;
use App\Models\SiteImage;
use GdImage;
use InvalidArgumentException;

/**
 * @phpstan-type Rgb array<int, int<0, 255>>
 * @phpstan-type Palette array{light: Rgb, soft: Rgb, base: Rgb, dark: Rgb, other: Rgb}
 *
 * Abstract artwork drawn in a website's own brand color, so a new page can look
 * finished before the owner has photos. Nothing is downloaded or licensed: every
 * image is generated from code and added to the media library only on request.
 */
class SampleImages
{
    /** @var array<string, string> */
    public const STYLES = [
        'aurora' => 'Aurora',
        'waves' => 'Waves',
        'dunes' => 'Dunes',
        'rings' => 'Rings',
        'facets' => 'Facets',
        'dots' => 'Dots',
    ];

    public const WIDTH = 1600;

    public const HEIGHT = 1000;

    /** Sampled at twice the size and shrunk so edges stay smooth. */
    private const SUPERSAMPLE = 2;

    public static function accent(Site $site): string
    {
        $accent = $site->theme['accent'] ?? SiteDesign::DEFAULT_THEME['accent'];

        return preg_match('/^#[0-9a-f]{6}$/i', $accent) === 1 ? $accent : SiteDesign::DEFAULT_THEME['accent'];
    }

    /** The library copy of a style if the owner already has one, so repeats never pile up. */
    public static function ensure(Site $site, string $style): SiteImage
    {
        $label = self::STYLES[$style] ?? throw new InvalidArgumentException('Unknown sample image.');

        return $site->images()->whereNull('archived_at')->where('name', $label)->where('mime_type', 'image/webp')->oldest()->first()
            ?? self::import($site, $style);
    }

    public static function import(Site $site, string $style): SiteImage
    {
        return SiteImageStore::add(
            $site,
            self::STYLES[$style] ?? throw new InvalidArgumentException('Unknown sample image.'),
            'image/webp',
            self::render($style, self::accent($site), self::WIDTH, self::HEIGHT),
        );
    }

    /**
     * WebP bytes. The same style and color always produce the same picture.
     *
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    public static function render(string $style, string $accent, int $width, int $height): string
    {
        if (! isset(self::STYLES[$style])) {
            throw new InvalidArgumentException('Unknown sample image.');
        }

        $palette = self::palette($accent);
        mt_srand(crc32($style));

        $image = match ($style) {
            'aurora' => self::aurora($palette, $width, $height),
            'waves' => self::waves($palette, $width, $height, dunes: false),
            'dunes' => self::waves($palette, $width, $height, dunes: true),
            'rings' => self::rings($palette, $width, $height),
            'facets' => self::facets($palette, $width, $height),
            'dots' => self::dots($palette, $width, $height),
        };

        ob_start();
        imagewebp($image, null, 82);

        return (string) ob_get_clean();
    }

    /**
     * @return Palette
     */
    private static function palette(string $accent): array
    {
        $base = [self::channel(intval(substr($accent, 1, 2), 16)), self::channel(intval(substr($accent, 3, 2), 16)), self::channel(intval(substr($accent, 5, 2), 16))];
        [$h, $s, $l] = self::toHsl($base);

        return [
            'light' => self::mix($base, [255, 255, 255], 0.86),
            'soft' => self::mix($base, [255, 255, 255], 0.55),
            'base' => $base,
            'dark' => self::mix($base, [0, 0, 0], 0.4),
            // A neighboring hue keeps the art from looking like one flat wash.
            'other' => self::fromHsl(fmod($h + 0.09, 1.0), min(1.0, $s * 0.9 + 0.05), max(0.35, min(0.62, $l))),
        ];
    }

    /**
     * @param  Rgb  $a
     * @param  Rgb  $b
     * @return Rgb
     */
    private static function mix(array $a, array $b, float $amount): array
    {
        return array_map(fn (int $i): int => self::channel((int) round($a[$i] + ($b[$i] - $a[$i]) * $amount)), [0, 1, 2]);
    }

    /**
     * @param  Rgb  $rgb
     * @return array{float, float, float}
     */
    private static function toHsl(array $rgb): array
    {
        [$r, $g, $b] = array_map(fn (int $c): float => $c / 255, $rgb);
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;

        if ($max === $min) {
            return [0.0, 0.0, $l];
        }

        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        $h = match (true) {
            $max === $r => ($g - $b) / $d + ($g < $b ? 6 : 0),
            $max === $g => ($b - $r) / $d + 2,
            default => ($r - $g) / $d + 4,
        };

        return [$h / 6, $s, $l];
    }

    /** @return Rgb */
    private static function fromHsl(float $h, float $s, float $l): array
    {
        $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
        $p = 2 * $l - $q;
        $channel = function (float $t) use ($p, $q): int {
            $t = $t < 0 ? $t + 1 : ($t > 1 ? $t - 1 : $t);
            $value = match (true) {
                $t < 1 / 6 => $p + ($q - $p) * 6 * $t,
                $t < 1 / 2 => $q,
                $t < 2 / 3 => $p + ($q - $p) * (2 / 3 - $t) * 6,
                default => $p,
            };

            return self::channel((int) round($value * 255));
        };

        return [$channel($h + 1 / 3), $channel($h), $channel($h - 1 / 3)];
    }

    /** @return int<0, 255> */
    private static function channel(int $value): int
    {
        return max(0, min(255, $value));
    }

    /**
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private static function canvas(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, true);

        return $image;
    }

    /** @param Rgb $rgb */
    private static function color(GdImage $image, array $rgb, float $opacity = 1.0): int
    {
        return (int) imagecolorallocatealpha($image, $rgb[0], $rgb[1], $rgb[2], max(0, min(127, (int) round(127 * (1 - $opacity)))));
    }

    /**
     * @param  Rgb  $from
     * @param  Rgb  $to
     */
    private static function verticalGradient(GdImage $image, array $from, array $to): void
    {
        $width = imagesx($image);
        $height = imagesy($image);

        for ($y = 0; $y < $height; $y++) {
            $row = self::mix($from, $to, $y / max(1, $height - 1));
            imagefilledrectangle($image, 0, $y, $width, $y, self::color($image, $row));
        }
    }

    /**
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private static function shrink(GdImage $large, int $width, int $height): GdImage
    {
        $image = self::canvas($width, $height);
        imagecopyresampled($image, $large, 0, 0, 0, 0, $width, $height, imagesx($large), imagesy($large));

        return $image;
    }

    /**
     * @param  Palette  $palette
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private static function aurora(array $palette, int $width, int $height): GdImage
    {
        // Compute a small field of color and stretch it: the stretch is the blur.
        $cols = 160;
        $rows = max(1, (int) round($cols * $height / $width));
        $small = self::canvas($cols, $rows);
        $blobs = [
            [0.15, 0.2, 0.55, $palette['base']],
            [0.85, 0.15, 0.5, $palette['other']],
            [0.6, 0.95, 0.6, $palette['dark']],
            [0.05, 0.9, 0.4, $palette['soft']],
        ];

        for ($y = 0; $y < $rows; $y++) {
            for ($x = 0; $x < $cols; $x++) {
                $u = $x / ($cols - 1);
                $v = $y / ($rows - 1);
                $pixel = self::mix($palette['light'], $palette['soft'], ($u + $v) / 2);

                foreach ($blobs as [$cx, $cy, $radius, $color]) {
                    $distance = (($u - $cx) ** 2 + (($v - $cy) * $height / $width) ** 2) / ($radius ** 2);
                    $pixel = self::mix($pixel, $color, min(0.95, exp(-$distance * 2.2)));
                }

                imagesetpixel($small, $x, $y, self::color($small, $pixel));
            }
        }

        $image = self::canvas($width, $height);
        imagecopyresampled($image, $small, 0, 0, 0, 0, $width, $height, $cols, $rows);
        for ($pass = 0; $pass < 3; $pass++) {
            imagefilter($image, IMG_FILTER_GAUSSIAN_BLUR);
        }

        return $image;
    }

    /**
     * @param  Palette  $palette
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private static function waves(array $palette, int $width, int $height, bool $dunes): GdImage
    {
        $scale = self::SUPERSAMPLE;
        $w = $width * $scale;
        $h = $height * $scale;
        $large = self::canvas($w, $h);
        self::verticalGradient($large, $palette['light'], $dunes ? self::mix($palette['other'], [255, 255, 255], 0.7) : $palette['soft']);

        $layers = 5;
        for ($layer = 0; $layer < $layers; $layer++) {
            $depth = $layer / ($layers - 1);
            $base = $h * (0.38 + 0.12 * $layer);
            $amplitude = $h * ($dunes ? 0.11 : 0.06) * (1 - 0.25 * $depth);
            $frequency = ($dunes ? 1.1 : 2.2) + $layer * 0.35;
            $phase = mt_rand(0, 628) / 100;
            $points = [0, $h];

            for ($x = 0; $x <= $w; $x += 8) {
                $t = $x / $w * M_PI * 2 * $frequency + $phase;
                // Dunes lean to one side; waves are even.
                $y = $base + $amplitude * ($dunes ? sin($t) + 0.4 * sin($t * 2.3) : sin($t));
                array_push($points, $x, (int) $y);
            }

            array_push($points, $w, $h);
            $fill = self::mix($palette['soft'], $dunes ? $palette['other'] : $palette['dark'], 0.15 + 0.75 * $depth);
            imagefilledpolygon($large, $points, self::color($large, $fill, 0.55 + 0.4 * $depth));
        }

        return self::shrink($large, $width, $height);
    }

    /**
     * @param  Palette  $palette
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private static function rings(array $palette, int $width, int $height): GdImage
    {
        $scale = self::SUPERSAMPLE;
        $large = self::canvas($width * $scale, $height * $scale);
        self::verticalGradient($large, $palette['light'], $palette['soft']);
        $cx = (int) ($width * $scale * 0.78);
        $cy = (int) ($height * $scale * 0.35);
        $step = (int) ($height * $scale * 0.085);

        for ($ring = 11; $ring >= 1; $ring--) {
            $depth = $ring / 11;
            $fill = self::mix($palette['base'], $palette['light'], $depth * 0.85);
            imagefilledellipse($large, $cx, $cy, $step * $ring * 2, $step * $ring * 2, self::color($large, $fill, 0.35 + 0.5 * (1 - $depth)));
        }

        return self::shrink($large, $width, $height);
    }

    /**
     * @param  Palette  $palette
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private static function facets(array $palette, int $width, int $height): GdImage
    {
        $scale = self::SUPERSAMPLE;
        $w = $width * $scale;
        $h = $height * $scale;
        $large = self::canvas($w, $h);
        $columns = 10;
        $rows = 7;
        $cw = $w / $columns;
        $rh = $h / $rows;
        $points = [];

        for ($row = 0; $row <= $rows; $row++) {
            for ($column = 0; $column <= $columns; $column++) {
                $edge = $row === 0 || $row === $rows || $column === 0 || $column === $columns;
                $jitter = $edge ? 0 : 0.28;
                $points[$row][$column] = [
                    $column * $cw + ($column > 0 && $column < $columns ? (mt_rand(-100, 100) / 100) * $cw * $jitter : 0),
                    $row * $rh + ($row > 0 && $row < $rows ? (mt_rand(-100, 100) / 100) * $rh * $jitter : 0),
                ];
            }
        }

        for ($row = 0; $row < $rows; $row++) {
            for ($column = 0; $column < $columns; $column++) {
                [$a, $b, $c, $d] = [$points[$row][$column], $points[$row][$column + 1], $points[$row + 1][$column + 1], $points[$row + 1][$column]];

                foreach ([[$a, $b, $c], [$a, $c, $d]] as $triangle) {
                    $position = ($row / $rows + $column / $columns) / 2;
                    $shade = max(0, min(1, $position + (mt_rand(-100, 100) / 100) * 0.18));
                    $fill = self::mix(self::mix($palette['light'], $palette['soft'], $shade), $palette['other'], $shade * 0.35);
                    imagefilledpolygon($large, [(int) $triangle[0][0], (int) $triangle[0][1], (int) $triangle[1][0], (int) $triangle[1][1], (int) $triangle[2][0], (int) $triangle[2][1]], self::color($large, $fill));
                }
            }
        }

        return self::shrink($large, $width, $height);
    }

    /**
     * @param  Palette  $palette
     * @param  int<1, max>  $width
     * @param  int<1, max>  $height
     */
    private static function dots(array $palette, int $width, int $height): GdImage
    {
        $scale = self::SUPERSAMPLE;
        $w = $width * $scale;
        $h = $height * $scale;
        $large = self::canvas($w, $h);
        self::verticalGradient($large, $palette['light'], self::mix($palette['light'], $palette['soft'], 0.6));
        $columns = 16;
        $cell = $w / $columns;
        $rows = (int) ceil($h / $cell);

        for ($row = 0; $row < $rows; $row++) {
            for ($column = 0; $column < $columns; $column++) {
                $position = ($column / $columns + $row / $rows) / 2;
                $radius = $cell * (0.08 + 0.34 * $position);
                $fill = self::mix($palette['soft'], $palette['base'], $position);
                imagefilledellipse($large, (int) (($column + 0.5) * $cell), (int) (($row + 0.5) * $cell), (int) ($radius * 2), (int) ($radius * 2), self::color($large, $fill, 0.9));
            }
        }

        return self::shrink($large, $width, $height);
    }
}
