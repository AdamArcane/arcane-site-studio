<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class PasskeyTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_configured_origin_uses_its_own_relying_party_id(): void
    {
        config([
            'passkeys.relying_party_id' => 'studio.example.test',
            'passkeys.allowed_origins' => [
                'https://studio.example.test',
                'https://dev.tailnet.example.test:8444',
            ],
        ]);

        $this->getJson('https://studio.example.test/passkeys/login/options')
            ->assertOk()
            ->assertJsonPath('options.rpId', 'studio.example.test');

        // The proxy terminates TLS and preserves the public host and port.
        $this->getJson('http://dev.tailnet.example.test:8444/passkeys/login/options')
            ->assertOk()
            ->assertJsonPath('options.rpId', 'dev.tailnet.example.test');

        $this->getJson('https://dev.tailnet.example.test:8443/passkeys/login/options')
            ->assertForbidden();

        $this->getJson('https://unlisted.example.test/passkeys/login/options', [
            'X-Forwarded-Host' => 'studio.example.test',
        ])->assertForbidden();

        $this->assertSame('studio.example.test', config('passkeys.relying_party_id'));
        $this->assertCount(2, config('passkeys.allowed_origins'));
    }

    public function test_passkey_enrollment_requires_a_signed_in_user_and_recent_confirmation(): void
    {
        $this->getJson(route('passkey.registration-options'))->assertUnauthorized();

        $user = User::factory()->create();
        $this->actingAs($user)
            ->getJson(route('passkey.registration-options'))
            ->assertStatus(423);

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->getJson(route('passkey.registration-options'))
            ->assertOk()
            ->assertJsonPath('options.authenticatorSelection.residentKey', 'required')
            ->assertJsonPath('options.authenticatorSelection.userVerification', 'required')
            ->assertSessionHas('passkey.registration_options');
    }

    public function test_confirmation_offers_passkeys_only_to_users_who_have_enrolled_one(): void
    {
        $owner = User::factory()->create();
        $passkey = $owner->passkeys()->create([
            'name' => 'Work laptop',
            'credential_id' => 'dGVzdC1jcmVkZW50aWFs',
            'credential' => [],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('password.confirm'))
            ->assertInertia(fn (Assert $page) => $page->where('canUsePasskeys', false));

        $this->actingAs($owner)
            ->get(route('password.confirm'))
            ->assertInertia(fn (Assert $page) => $page->where('canUsePasskeys', true));

        $this->getJson(route('passkey.confirm-options'))
            ->assertOk()
            ->assertJsonPath('options.allowCredentials.0.id', $passkey->credential_id)
            ->assertJsonCount(1, 'options.allowCredentials');
    }

    public function test_passkeys_are_listed_and_removable_only_by_their_owner(): void
    {
        $owner = User::factory()->create();
        $passkey = $owner->passkeys()->create([
            'name' => 'Work laptop',
            'credential_id' => 'YWNjb3VudC1jcmVkZW50aWFs',
            'credential' => [],
        ]);

        $this->actingAs(User::factory()->create())
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('passkeys', []));

        $this->deleteJson(route('passkey.destroy', $passkey))->assertForbidden();
        $this->assertModelExists($passkey);

        $this->actingAs($owner)
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('passkeys.0.name', 'Work laptop')
                ->missing('passkeys.0.credential')
                ->missing('passkeys.0.credential_id'));

        $this->deleteJson(route('passkey.destroy', $passkey))->assertOk();
        $this->assertModelMissing($passkey);
    }

    public function test_login_hides_passkeys_when_disabled(): void
    {
        $this->get(route('login'))
            ->assertInertia(fn (Assert $page) => $page->where('canUsePasskeys', true));

        config(['fortify.features' => array_diff(config('fortify.features'), [Features::passkeys()])]);

        $this->get(route('login'))
            ->assertInertia(fn (Assert $page) => $page->where('canUsePasskeys', false));
    }
}
