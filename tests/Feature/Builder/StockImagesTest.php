<?php

use App\Models\User;
use App\SiteDesign\SiteImageStorage;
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
    expect($image->name)->toBe('Photo by Ada (Pexels)')->and($image->mime_type)->toBe('image/jpeg');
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
