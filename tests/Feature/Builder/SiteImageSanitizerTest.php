<?php

use App\Models\User;
use App\SiteDesign\SiteImageSanitizer;
use App\SiteDesign\SiteImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('site-media');
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();
});

/** A JPEG carrying an EXIF orientation and a recognizable private string. */
function photoWithMetadata(int $width, int $height, int $orientation): string
{
    ob_start();
    imagejpeg(imagecreatetruecolor($width, $height));
    $jpeg = (string) ob_get_clean();
    // Little-endian TIFF with one IFD entry: tag 0x0112 (Orientation).
    $tiff = 'II'.pack('vVvvvVvvV', 42, 8, 1, 0x0112, 3, 1, $orientation, 0, 0);
    $exif = "Exif\0\0".$tiff.'PRIVATE-LOCATION';

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
}

function storedImage(User $owner, string $name, string $contents): string
{
    $site = $owner->sites()->sole();
    test()->postJson(route('site-media.store', $site), [
        'image' => UploadedFile::fake()->createWithContent($name, $contents),
    ])->assertCreated();

    return Storage::disk('site-media')->get(SiteImageStorage::path($site, $site->images()->sole()->id));
}

it('drops photo metadata and keeps the picture upright', function () {
    $stored = storedImage($this->owner, 'photo.jpg', photoWithMetadata(40, 20, 6));

    expect($stored)->not->toContain('PRIVATE-LOCATION')->not->toContain('Exif')
        ->and(array_slice(getimagesizefromstring($stored), 0, 2))->toBe([20, 40]);
});

it('scales down large images', function () {
    $stored = storedImage($this->owner, 'wide.jpg', photoWithMetadata(3200, 1600, 1));

    expect(array_slice(getimagesizefromstring($stored), 0, 2))->toBe([SiteImageSanitizer::MAX_EDGE, 1280]);
});

it('keeps transparency', function (string $extension, string $encode) {
    $source = imagecreatetruecolor(3000, 10);
    imagealphablending($source, false);
    imagesavealpha($source, true);
    imagefill($source, 0, 0, imagecolorallocatealpha($source, 0, 0, 0, 127));
    ob_start();
    $encode($source);
    $stored = imagecreatefromstring(storedImage($this->owner, "clear.{$extension}", (string) ob_get_clean()));

    expect(imagecolorsforindex($stored, imagecolorat($stored, 5, 2))['alpha'])->toBe(127);
})->with([
    'PNG' => ['png', 'imagepng'],
    'WebP' => ['webp', 'imagewebp'],
]);

it('rejects a damaged image without keeping it', function () {
    $this->postJson(route('site-media.store', $this->site), [
        'image' => UploadedFile::fake()->createWithContent('broken.jpg', substr(photoWithMetadata(40, 20, 1), 0, 60)),
    ])->assertUnprocessable()->assertJsonValidationErrors('image');

    expect($this->site->images()->exists())->toBeFalse()
        ->and(Storage::disk('site-media')->allFiles())->toBe([]);
});
