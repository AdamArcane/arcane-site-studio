<?php

use App\Models\User;
use App\SiteDesign\SiteImageStorage;
use App\SiteGeneration\GeneratedPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function stockJpeg(): string
{
    $image = imagecreatetruecolor(40, 30);
    ob_start();
    imagejpeg($image);

    return (string) ob_get_clean();
}

beforeEach(function () {
    Storage::fake('site-media');
    config(['services.pexels.key' => 'test-key']);
    $this->owner = User::factory()->create();
    $this->actingAs($this->owner)->post(route('sites.store'), ['name' => 'Studio North']);
    $this->site = $this->owner->sites()->sole();
});

it('searches Pexels and returns thumbnails', function () {
    Http::fake(['api.pexels.com/v1/search*' => Http::response([
        'next_page' => 'https://api.pexels.com/v1/search?page=2',
        'photos' => [
            ['id' => 7, 'alt' => 'A cafe', 'photographer' => 'Ada', 'width' => 400, 'height' => 300, 'src' => ['medium' => 'https://images.pexels.com/photos/7/m.jpeg']],
            ['id' => 8, 'src' => ['medium' => 'https://evil.example/x.jpeg']],
        ],
    ])]);

    $this->getJson(route('stock-images.index', [$this->site, 'q' => 'cafe']))
        ->assertOk()
        ->assertJsonCount(1, 'photos')
        ->assertJsonPath('photos.0.id', 7)
        ->assertJsonPath('hasMore', true);
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'test-key') && $request['query'] === 'cafe');
});

it('copies a chosen photo into the media library', function () {
    Http::fake([
        'api.pexels.com/v1/photos/7' => Http::response(['photographer' => 'Ada', 'src' => ['large2x' => 'https://images.pexels.com/photos/7/l.jpeg']]),
        'images.pexels.com/*' => Http::response(stockJpeg(), 200, ['Content-Type' => 'image/jpeg']),
    ]);

    $this->postJson(route('stock-images.store', $this->site), ['photo' => 7])->assertCreated();

    $image = $this->site->images()->sole();
    expect($image->name)->toBe('Photo by Ada (Pexels 7)')->and($image->mime_type)->toBe('image/jpeg');
    Storage::disk('site-media')->assertExists(SiteImageStorage::path($this->site, $image->id));
});

it('refuses non-Pexels download hosts and non-image bytes', function () {
    Http::fake([
        'api.pexels.com/v1/photos/7' => Http::response(['src' => ['large2x' => 'https://evil.example/l.jpeg']]),
        'api.pexels.com/v1/photos/8' => Http::response(['src' => ['large2x' => 'https://images.pexels.com/photos/8/l.jpeg']]),
        'images.pexels.com/*' => Http::response('<html>nope</html>'),
    ]);

    $this->postJson(route('stock-images.store', $this->site), ['photo' => 7])->assertUnprocessable()->assertJsonValidationErrors('photo');
    $this->postJson(route('stock-images.store', $this->site), ['photo' => 8])->assertUnprocessable()->assertJsonValidationErrors('photo');
    expect($this->site->images()->count())->toBe(0);
});

it('is off without an API key and flags the editor accordingly', function () {
    config(['services.pexels.key' => null]);

    $this->getJson(route('stock-images.index', [$this->site, 'q' => 'cafe']))->assertNotFound();
    $this->postJson(route('stock-images.store', $this->site), ['photo' => 7])->assertNotFound();
    $this->get(route('site-chrome.edit', $this->site))->assertInertia(fn ($page) => $page->where('design.stockImages', false));

    config(['services.pexels.key' => 'k']);
    $this->get(route('site-chrome.edit', $this->site))->assertInertia(fn ($page) => $page->where('design.stockImages', true));
});

it('keeps stock search private to the website owner', function () {
    Http::fake();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->getJson(route('stock-images.index', [$this->site, 'q' => 'cafe']))->assertNotFound();
    $this->actingAs($stranger)->postJson(route('stock-images.store', $this->site), ['photo' => 7])->assertNotFound();
    Http::assertNothingSent();
});

it('gives generated pages stock photos the library does not already hold', function () {
    Http::fake([
        'api.pexels.com/v1/search*' => Http::response(['photos' => array_map(fn (int $id) => [
            'id' => $id, 'alt' => "Bread {$id}", 'src' => ['medium' => "https://images.pexels.com/photos/{$id}/m.jpeg"],
        ], [7, 8])]),
        'api.pexels.com/v1/photos/*' => Http::response(['photographer' => 'Ada', 'src' => ['large2x' => 'https://images.pexels.com/photos/7/l.jpeg']]),
        'images.pexels.com/*' => Http::response(stockJpeg()),
    ]);
    $section = ['type' => 'Hero', 'heading' => 'Bread', 'body' => null, 'layout' => 'split', 'image' => 'waves', 'imageQuery' => 'sourdough loaf'];

    $content = GeneratedPage::document(['sections' => [$section, ['type' => 'ImageText', 'body' => 'Baked daily.'] + $section]], ['home'], $this->site)['content'];

    expect($content[0]['props'])->toMatchArray(['alt' => 'Bread 7', 'layout' => 'split'])
        ->and($content[1]['props']['alt'])->toBe('Bread 8')
        ->and($this->site->images()->pluck('name')->sort()->values()->all())->toBe(['Photo by Ada (Pexels 7)', 'Photo by Ada (Pexels 8)']);
    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/search') && $request['orientation'] === 'landscape');
});

it('falls back to sample art when a photo cannot be fetched', function (int $status, ?int $deadline) {
    Http::fake(['api.pexels.com/*' => Http::response(['photos' => []], $status)]);

    $props = GeneratedPage::document(['sections' => [
        ['type' => 'Hero', 'heading' => 'Bread', 'body' => null, 'image' => 'waves', 'imageQuery' => 'sourdough loaf'],
    ]], ['home'], $this->site, $deadline)['content'][0]['props'];

    expect($this->site->images()->sole()->name)->toBe('Waves')
        ->and($props['assetId'])->toBe($this->site->images()->sole()->id);
})->with([
    'Pexels is down' => [500, null],
    'nothing matches' => [200, null],
    'out of time' => [200, 1],
]);
