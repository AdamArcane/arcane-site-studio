<?php

use App\Billing\AccountPlan;
use App\Billing\AiAllowance;
use App\Billing\Billing;
use App\Models\User;
use App\SiteDesign\SiteImageQuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['billing.account_plans' => true]);
});

it('limits free accounts to one active website', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->post(route('sites.store'), ['name' => 'First'])->assertRedirect();
    $this->post(route('sites.store'), ['name' => 'Second'])->assertSessionHasErrors('name');
    expect($owner->sites()->count())->toBe(1);
});

it('includes three sites on plus and frees archived slots', function () {
    $owner = User::factory()->create();
    $owner->forceFill(['account_plan' => 'plus', 'account_plan_ends_at' => now()->addMonth()])->save();

    $this->actingAs($owner);
    foreach (['One', 'Two', 'Three'] as $name) {
        $this->post(route('sites.store'), ['name' => $name])->assertRedirect();
    }
    $this->post(route('sites.store'), ['name' => 'Four'])->assertSessionHasErrors('name');

    $site = $owner->sites()->firstOrFail();
    expect($site->hasPlus())->toBeTrue();
    $site->forceFill(['archived_at' => now()])->save();
    $this->post(route('sites.store'), ['name' => 'Four'])->assertRedirect();
    expect(AccountPlan::activeSites($owner))->toBe(3);
});

it('expires paid entitlements without deleting websites', function () {
    $owner = User::factory()->create();
    $owner->forceFill(['account_plan' => 'plus', 'account_plan_ends_at' => now()->subDay()])->save();
    $site = $owner->sites()->create(['name' => 'First']);
    $owner->sites()->create(['name' => 'Second']);

    expect(AccountPlan::for($owner))->toBe('free')
        ->and($site->hasPlus())->toBeFalse()
        ->and(Billing::websitesBlockingAnother($owner))->toHaveCount(2)
        ->and($owner->sites()->count())->toBe(2);
});

it('shares paid AI usage between sites but not other accounts', function () {
    config(['billing.ai.plus.edit' => 2]);
    $owner = User::factory()->create();
    $owner->forceFill(['account_plan' => 'plus', 'account_plan_ends_at' => now()->addMonth()])->save();
    $first = $owner->sites()->create(['name' => 'First']);
    $second = $owner->sites()->create(['name' => 'Second']);
    $other = User::factory()->create();
    $other->forceFill(['account_plan' => 'plus', 'account_plan_ends_at' => now()->addMonth()])->save();
    $third = $other->sites()->create(['name' => 'Other']);

    DB::transaction(fn () => AiAllowance::reserve($first, AiAllowance::EDIT, 'account-test', 'edit'));
    expect(AiAllowance::for($second, AiAllowance::EDIT)['remaining'])->toBe(1)
        ->and(AiAllowance::for($third, AiAllowance::EDIT)['remaining'])->toBe(2);
});

it('shares image storage including archived websites but not other accounts', function () {
    $owner = User::factory()->create();
    $first = $owner->sites()->create(['name' => 'First']);
    $second = $owner->sites()->create(['name' => 'Second']);
    $third = User::factory()->create()->sites()->create(['name' => 'Other']);
    $first->images()->create(['name' => 'Image', 'mime_type' => 'image/png', 'bytes' => 123]);
    $first->forceFill(['archived_at' => now()])->save();

    expect(SiteImageQuota::used($second))->toBe(123)
        ->and(SiteImageQuota::used($third))->toBe(0);
});

it('keeps the existing stripe checkout unavailable in account mode', function () {
    $owner = User::factory()->create();
    $site = $owner->sites()->create(['name' => 'First']);

    $this->actingAs($owner)->post(route('billing.checkout', $site), ['interval' => 'monthly'])->assertNotFound();
    $this->post(route('billing.portal'))->assertNotFound();
});
