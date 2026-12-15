<?php

use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('publishes all three real demo snapshots once and keeps the existing websites on a retry', function () {
    Storage::fake('site-media');
    $owner = User::factory()->create();

    $this->artisan('marketing:publish-examples', ['email' => $owner->email])->assertSuccessful();
    $this->artisan('marketing:publish-examples', ['email' => $owner->email])->assertSuccessful();
    $this->assertDatabaseCount('sites', 3);
    $this->assertDatabaseCount('site_publications', 3);

    foreach (array_keys(config('marketing-examples.examples')) as $slug) {
        $site = Site::query()->where('public_subdomain', 'demo-'.$slug)->sole();
        expect($site->user_id)->toBe($owner->id)
            ->and($site->live_publication_id)->not->toBeNull()
            ->and($site->contact_notifications_enabled)->toBeFalse();
        $this->get('http://demo-'.$slug.'.sites.example.test/')->assertOk()->assertViewIs('published')
            ->assertViewHas('title', $site->name);
    }
});
