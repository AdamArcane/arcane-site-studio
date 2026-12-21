<?php

use App\Billing\SiteLimitGrace;
use App\Mail\SiteLimitNotice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['billing.account_plans' => true]);
    Mail::fake();
});

function lapsedOwner(array $names = ['First', 'Second', 'Third']): User
{
    $owner = User::factory()->create();
    foreach ($names as $name) {
        $owner->sites()->create(['name' => $name]);
    }

    return $owner;
}

function activeNames(User $owner): array
{
    return $owner->sites()->whereNull('archived_at')->orderBy('id')->pluck('name')->all();
}

it('gives thirty days notice once before archiving anything', function () {
    $owner = lapsedOwner();

    $this->artisan('billing:site-limit')->assertSuccessful();
    $deadline = $owner->refresh()->site_limit_deadline;
    $this->travel(29)->days();
    $this->artisan('billing:site-limit')->assertSuccessful();

    expect($deadline->isSameDay(now()->addDay()))->toBeTrue()
        ->and(activeNames($owner))->toBe(['First', 'Second', 'Third']);
    Mail::assertQueuedCount(1);
    Mail::assertQueued(SiteLimitNotice::class, fn (SiteLimitNotice $mail) => $mail->hasTo($owner->email) && $mail->deadline !== null);
});

it('keeps the chosen website when the grace period ends', function () {
    $owner = lapsedOwner();
    $first = $owner->sites()->oldest('id')->firstOrFail();
    SiteLimitGrace::review($owner);

    $this->actingAs($owner)->put(route('billing.keep-site'), ['site' => $first->id])->assertRedirect(route('billing.edit'));
    $this->travel(31)->days();
    $this->artisan('billing:site-limit')->assertSuccessful();

    expect(activeNames($owner))->toBe(['First'])
        ->and($owner->sites()->count())->toBe(3)
        ->and($owner->refresh()->site_limit_deadline)->toBeNull()
        ->and($owner->keep_site_id)->toBeNull();
    Mail::assertQueued(SiteLimitNotice::class, fn (SiteLimitNotice $mail) => $mail->deadline === null && $mail->keptSiteName === 'First');
});

it('keeps the most recently published website without a choice', function () {
    $owner = lapsedOwner();
    $second = $owner->sites()->where('name', 'Second')->firstOrFail();
    $publication = $second->publications()->create(['snapshot' => []]);
    $second->forceFill(['live_publication_id' => $publication->id])->save();

    SiteLimitGrace::review($owner);
    $this->travel(31)->days();
    SiteLimitGrace::review($owner);

    expect(activeNames($owner))->toBe(['Second']);
});

it('ends the grace period when plus returns', function () {
    $owner = lapsedOwner();
    SiteLimitGrace::review($owner);
    $this->travel(31)->days();
    $owner->forceFill(['account_plan' => 'plus', 'account_plan_ends_at' => now()->addMonth()])->save();

    $this->artisan('billing:site-limit')->assertSuccessful();

    expect(activeNames($owner))->toHaveCount(3)
        ->and($owner->refresh()->site_limit_deadline)->toBeNull();
});

it('leaves operators and self-hosted installations alone', function () {
    $admin = lapsedOwner();
    $admin->forceFill(['is_admin' => true])->save();
    SiteLimitGrace::review($admin);

    config(['billing.account_plans' => false]);
    $owner = lapsedOwner();
    $this->artisan('billing:site-limit')->assertSuccessful();

    expect($admin->refresh()->site_limit_deadline)->toBeNull()
        ->and($owner->refresh()->site_limit_deadline)->toBeNull();
    Mail::assertNothingQueued();
});

it('shows the choice only while over the limit', function () {
    $owner = lapsedOwner();
    $this->actingAs($owner)->get(route('billing.edit'))
        ->assertInertia(fn (Assert $page) => $page->has('overLimit.websites', 3));

    $owner->sites()->where('name', '!=', 'First')->update(['archived_at' => now()]);
    $this->get(route('billing.edit'))->assertInertia(fn (Assert $page) => $page->where('overLimit', null));
});

it('refuses to keep another account’s website or an archived one', function () {
    $owner = lapsedOwner();
    $other = lapsedOwner(['Theirs'])->sites()->firstOrFail();
    $archived = $owner->sites()->create(['name' => 'Old']);
    $archived->forceFill(['archived_at' => now()])->save();

    $this->actingAs($owner);
    $this->put(route('billing.keep-site'), ['site' => $other->id])->assertSessionHasErrors('site');
    $this->put(route('billing.keep-site'), ['site' => $archived->id])->assertSessionHasErrors('site');

    expect($owner->refresh()->keep_site_id)->toBeNull();
});
