<?php

use App\Models\AiUsageRecord;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function makeAdmin(): User
{
    $admin = User::factory()->withTwoFactor()->create(['email' => 'admin@example.test']);
    $admin->forceFill(['is_admin' => true])->save();

    return $admin;
}

function recordTokens(int $userId, int $siteId, string $createdAt): void
{
    AiUsageRecord::query()->create([
        'user_id' => $userId, 'site_id' => $siteId, 'operation' => 'arcane_page_edit', 'model' => 'test-model',
        'input_tokens' => 100, 'cached_input_tokens' => 10, 'output_tokens' => 50, 'reasoning_tokens' => 5,
    ])->forceFill(['created_at' => $createdAt])->save();
}

dataset('admin pages', ['admin.usage', 'admin.accounts', 'admin.websites', 'admin.settings']);

it('hides the admin area from everyone but admins', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->withTwoFactor()->create())->get(route($route))->assertNotFound();
})->with('admin pages');

it('requires two-factor authentication from admins', function (string $route) {
    $admin = makeAdmin();
    $admin->forceFill(['two_factor_confirmed_at' => null])->save();

    $this->actingAs($admin)->get(route($route))->assertRedirect(route('security.edit'));
})->with('admin pages');

it('cannot be granted through registration or profile updates', function () {
    $this->post(route('register.store'), [
        'name' => 'Sam', 'email' => 'sam@example.test', 'is_admin' => true,
        'password' => 'a-Long-test-passw0rd!', 'password_confirmation' => 'a-Long-test-passw0rd!',
    ]);
    $user = User::query()->where('email', 'sam@example.test')->sole();
    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Sam', 'email' => $user->email, 'is_admin' => true]);

    expect($user->refresh()->is_admin)->toBeFalse();
});

it('grants and revokes access from the command line', function () {
    $user = User::factory()->create(['email' => 'owner@example.test']);

    $this->artisan('admin:set', ['email' => 'Owner@example.test'])->assertSuccessful();
    expect($user->refresh()->is_admin)->toBeTrue();
    $this->artisan('admin:set', ['email' => 'owner@example.test', '--revoke' => true])->assertSuccessful();
    expect($user->refresh()->is_admin)->toBeFalse();
    $this->artisan('admin:set', ['email' => 'nobody@example.test'])->assertFailed();
});

it('shows accounts, websites and usage without customer content', function () {
    $admin = makeAdmin();
    $owner = User::factory()->create(['name' => 'Riley', 'email' => 'riley@example.test']);
    $site = $owner->sites()->create(['name' => 'Studio North', 'website_brief' => 'Private brief text.']);
    $other = $admin->sites()->create(['name' => 'Admin site']);
    recordTokens($owner->id, (int) $site->getKey(), '2026-11-30 23:00:00');
    recordTokens($owner->id, (int) $site->getKey(), '2026-12-01 01:00:00');
    recordTokens($owner->id, (int) $site->getKey(), '2026-12-02 01:00:00');
    $this->actingAs($admin);

    $this->get(route('admin.usage'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $view) => $view->component('admin/usage')
            ->where('totals', ['accounts' => 2, 'websites' => 2, 'published' => 0])
            ->has('usage', 2)
            ->where('usage.0.month', '2026-12')
            ->where('usage.0.calls', 2)
            ->where('usage.0.input_tokens', 200)
            ->where('usage.1.month', '2026-11'));

    $this->get(route('admin.accounts', ['search' => 'riley']))->assertOk()
        ->assertInertia(fn (Assert $view) => $view->component('admin/accounts')
            ->has('accounts.data', 1)
            ->where('accounts.data.0.sites_count', 1)
            ->where('accounts.data.0.tokens', 450)
            ->missing('accounts.data.0.password'));

    $this->get(route('admin.websites', ['account' => $owner->id]))->assertOk()
        ->assertDontSee('Private brief text.')
        ->assertInertia(fn (Assert $view) => $view->component('admin/websites')
            ->has('websites.data', 1)
            ->where('websites.data.0.owner', 'riley@example.test')
            ->where('websites.data.0.published', false)
            ->where('websites.data.0.tokens', 450));

    $this->get(route('admin.websites', ['search' => 'Admin site']))
        ->assertInertia(fn (Assert $view) => $view->has('websites.data', 1)
            ->where('websites.data.0.id', (int) $other->getKey()));

    // Admin access does not open other accounts' websites.
    $this->get(route('sites.show', $site))->assertNotFound();
});

it('lets admins close and reopen registration', function () {
    $admin = makeAdmin();
    $this->actingAs($admin);

    $this->get(route('admin.settings'))->assertOk()
        ->assertInertia(fn (Assert $view) => $view->component('admin/settings')
            ->where('registrationEnabled', true));

    $this->patch(route('admin.settings.update'), ['registration_enabled' => false])->assertRedirect(route('admin.settings'));
    expect(AppSetting::current()->registration_enabled)->toBeFalse();

    $this->patch(route('admin.settings.update'), ['registration_enabled' => true])->assertRedirect(route('admin.settings'));
    expect(AppSetting::current()->registration_enabled)->toBeTrue();
});

it('keeps registration settings out of non-admin reach', function () {
    $this->actingAs(User::factory()->withTwoFactor()->create())
        ->patch(route('admin.settings.update'), ['registration_enabled' => false])
        ->assertNotFound();

    expect(AppSetting::current()->registration_enabled)->toBeTrue();
});

it('reads the setting again when the cache store serializes values', function () {
    config(['cache.default' => 'database']);
    AppSetting::current()->update(['registration_enabled' => false]);

    $this->get(route('login'))->assertOk();
    $this->get(route('login'))->assertOk()
        ->assertInertia(fn (Assert $view) => $view->where('registrationEnabled', false));
});

it('lets an admin choose the AI models and fall back to the server defaults', function () {
    config(['services.openai.site_model' => 'server-page-model', 'services.openai.rewrite_model' => 'server-small-model']);
    $this->actingAs(makeAdmin());

    $this->patch(route('admin.settings.models'), ['page_model' => 'gpt-6.2-sol', 'suggestion_model' => 'gpt-6.1-terra'])
        ->assertRedirect(route('admin.settings'));
    expect([AppSetting::pageModel(), AppSetting::suggestionModel()])->toBe(['gpt-6.2-sol', 'gpt-6.1-terra']);

    $this->patch(route('admin.settings.models'), ['page_model' => '', 'suggestion_model' => '']);
    expect([AppSetting::pageModel(), AppSetting::suggestionModel()])->toBe(['server-page-model', 'server-small-model']);

    $this->patch(route('admin.settings.models'), ['page_model' => 'unlisted-model', 'suggestion_model' => ''])
        ->assertSessionHasErrors('page_model');
});

it('keeps AI model settings out of non-admin reach', function () {
    $this->actingAs(User::factory()->create())
        ->patch(route('admin.settings.models'), ['page_model' => 'x', 'suggestion_model' => 'y'])
        ->assertNotFound();
    $this->post(route('admin.settings.models.refresh'))->assertNotFound();
});

it('updates the model list from the provider', function () {
    config(['services.openai.key' => 'fake-test-key']);
    Http::fake(['https://api.openai.com/v1/models' => Http::sequence()
        ->push(['data' => array_map(fn (string $id) => ['id' => $id], [
            'gpt-7-nova', 'gpt-6-luna', 'gpt-6-luna-2026-09-01', 'gpt-realtime-2', 'gpt-image-2', 'text-embedding-4', 'gpt-4o',
        ])])
        ->push([], 500)]);
    $this->actingAs(makeAdmin());

    $this->post(route('admin.settings.models.refresh'))->assertRedirect(route('admin.settings'));
    expect(AppSetting::availableModels())->toBe(['gpt-7-nova' => 'gpt-7-nova', 'gpt-6-luna' => 'GPT-6 Luna']);
    $this->patch(route('admin.settings.models'), ['page_model' => 'gpt-7-nova', 'suggestion_model' => ''])
        ->assertSessionHasNoErrors();

    $this->post(route('admin.settings.models.refresh'));
    expect(AppSetting::availableModels())->toHaveCount(2);
});
