<?php

use App\Models\User;
use App\SiteDesign\SampleImages;
use App\SiteDesign\SiteImageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('site-media');
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();
});

it('draws every sample style as a WebP image in the brand color', function (string $style) {
    $bytes = SampleImages::render($style, '#214d42', 320, 200);
    $image = imagecreatefromstring($bytes);

    expect(substr($bytes, 8, 4))->toBe('WEBP')
        ->and(imagesx($image))->toBe(320)
        ->and(imagesy($image))->toBe(200)
        ->and(SampleImages::render($style, '#214d42', 320, 200))->toBe($bytes)
        ->and(SampleImages::render($style, '#d94025', 320, 200))->not->toBe($bytes);
})->with(array_keys(SampleImages::STYLES));

it('adds a sample image to the media library on request', function () {
    $this->post(route('sample-images.store', $this->site), ['style' => 'waves'])
        ->assertRedirect(route('site-media.index', $this->site));

    $image = $this->site->images()->sole();
    expect($image->name)->toBe('Waves')->and($image->mime_type)->toBe('image/webp');
    Storage::disk('site-media')->assertExists(SiteImageStorage::path($this->site, $image->id));
    $this->get(route('site-media.show', [$this->site, $image]))->assertOk();
});

it('lists the sample styles on the media page and previews them with the brand color', function () {
    $this->get(route('site-media.index', $this->site))->assertInertia(
        fn ($page) => $page->has('samples', count(SampleImages::STYLES)),
    );
    $this->get(route('sample-images.show', [$this->site, 'aurora']))
        ->assertOk()->assertHeader('Content-Type', 'image/webp');
    $this->get(route('sample-images.show', [$this->site, 'nope']))->assertNotFound();
});

it('rejects unknown sample styles', function () {
    $this->postJson(route('sample-images.store', $this->site), ['style' => 'photo'])
        ->assertUnprocessable()->assertJsonValidationErrors('style');
    expect($this->site->images()->count())->toBe(0);
});

it('keeps sample images private to the website owner', function () {
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->post(route('sample-images.store', $this->site), ['style' => 'waves'])->assertNotFound();
    $this->actingAs($stranger)->get(route('sample-images.show', [$this->site, 'waves']))->assertNotFound();
    $this->post(route('sample-images.store', $this->site), ['style' => 'waves']);
    expect($stranger->sites()->count())->toBe(0);
});

it('reuses a sample already in the library and answers the editor with JSON', function () {
    $first = $this->postJson(route('sample-images.store', $this->site), ['style' => 'rings'])->assertCreated();
    $second = $this->postJson(route('sample-images.store', $this->site), ['style' => 'rings'])->assertCreated();

    expect($second->json('id'))->toBe($first->json('id'))
        ->and($this->site->images()->count())->toBe(1);

    $this->site->images()->sole()->forceFill(['archived_at' => now()])->save();
    $third = $this->postJson(route('sample-images.store', $this->site), ['style' => 'rings'])->assertCreated();
    expect($third->json('id'))->not->toBe($first->json('id'));
});

it('keeps the editor picker list aligned with the sample styles', function () {
    $script = file_get_contents(base_path('resources/js/builder/sample-images.ts'));

    foreach (SampleImages::STYLES as $id => $label) {
        expect($script)->toContain("{ id: '{$id}', label: '{$label}' }");
    }
    expect(substr_count($script, "{ id: '"))->toBe(count(SampleImages::STYLES));
});
