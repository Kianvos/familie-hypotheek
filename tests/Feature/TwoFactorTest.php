<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function otp(string $secret): string
    {
        return app(Google2FA::class)->oathTotp($secret, intdiv(now()->timestamp, 30));
    }

    /** @return array{User, string, list<string>} */
    private function enable(): array
    {
        $this->travelTo('2026-07-12 12:00:00');
        $user = User::factory()->create();
        $secret = $this->actingAs($user)->postJson('/api/two-factor/setup', ['current_password' => 'password'])
            ->assertOk()->json('secret');
        $codes = $this->postJson('/api/two-factor/confirm', ['code' => $this->otp($secret)])
            ->assertOk()->assertJsonCount(8, 'codes')->json('codes');

        return [$user->fresh(), $secret, $codes];
    }

    private function login(User $user): void
    {
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('two_factor_required', true);
        $this->assertGuest();
    }

    public function test_setup_requires_a_real_account_and_its_password(): void
    {
        $this->postJson('/api/two-factor/setup')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['demo' => true]))->postJson('/api/two-factor/setup')->assertForbidden();
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/api/two-factor/setup', ['current_password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson('/api/two-factor/confirm', ['code' => '123456'])->assertUnprocessable();
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_setup_expires_and_an_invalid_code_cannot_enable_two_factor(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $setup = $this->actingAs($user)->postJson('/api/two-factor/setup', ['current_password' => 'password'])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $setup->json('qr'));
        $this->postJson('/api/two-factor/confirm', ['code' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->travel(11)->minutes();
        $this->postJson('/api/two-factor/confirm', ['code' => $this->otp($setup->json('secret'))])
            ->assertUnprocessable()->assertJsonPath('message', 'De koppeling is verlopen. Start opnieuw.');
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_only_a_fresh_app_code_completes_login_and_secrets_stay_private(): void
    {
        [$user, $secret, $codes] = $this->enable();
        $this->assertNotSame($secret, $user->getRawOriginal('two_factor_secret'));
        $this->assertStringNotContainsString(str_replace('-', '', $codes[0]), $user->getRawOriginal('two_factor_recovery_codes'));
        $this->getJson('/api/state')->assertJsonPath('user.two_factor', true)
            ->assertDontSee($secret)->assertDontSee($codes[0])->assertDontSee('two_factor_secret');
        $this->postJson('/api/logout')->assertOk();
        $this->postJson('/api/two-factor/challenge', ['code' => $codes[0]])->assertUnprocessable();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnprocessable();
        $this->login($user);
        $this->getJson('/api/state')->assertJsonPath('user', null);
        $this->getJson('/api/documents/jaar')->assertUnauthorized();
        $this->postJson('/api/two-factor/challenge', ['code' => $this->otp($secret)])->assertUnprocessable();

        $this->travel(30)->seconds();
        $this->postJson('/api/two-factor/challenge', ['code' => $this->otp($secret)])->assertOk()->assertJsonPath('recovered', false);
        $this->assertAuthenticatedAs($user);
        $this->postJson('/api/logout')->assertOk();
        $this->login($user);
        $this->postJson('/api/two-factor/challenge', ['code' => $this->otp($secret)])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_recovery_codes_work_once_and_replacement_invalidates_the_old_set(): void
    {
        [$user, , $codes] = $this->enable();
        $this->postJson('/api/logout')->assertOk();
        $this->login($user);
        $this->postJson('/api/two-factor/challenge', ['code' => strtolower($codes[0])])->assertOk()->assertJsonPath('recovered', true);
        $this->getJson('/api/state')->assertJsonPath('user.recovery_remaining', 7);
        $this->postJson('/api/logout')->assertOk();
        $this->login($user);
        $this->postJson('/api/two-factor/challenge', ['code' => $codes[0]])->assertUnprocessable();
        $this->assertGuest();
        $this->postJson('/api/two-factor/challenge', ['code' => $codes[1]])->assertOk();

        $new = $this->postJson('/api/two-factor/manage', ['action' => 'replace', 'current_password' => 'password'])
            ->assertOk()->assertJsonCount(8, 'codes')->json('codes');
        $this->postJson('/api/logout')->assertOk();
        $this->login($user);
        $this->postJson('/api/two-factor/challenge', ['code' => $codes[2]])->assertUnprocessable();
        $this->postJson('/api/two-factor/challenge', ['code' => $new[0]])->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_disabling_requires_both_factors_and_restores_password_login(): void
    {
        [$user, , $codes] = $this->enable();
        $data = ['action' => 'disable', 'current_password' => 'password'];
        $this->postJson('/api/two-factor/manage', $data)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/two-factor/manage', [...$data, 'current_password' => 'wrong', 'code' => $codes[0]])
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson('/api/two-factor/manage', [...$data, 'code' => $codes[0]])->assertOk();
        $this->assertNull($user->fresh()->two_factor_recovery_codes);
        $this->postJson('/api/logout')->assertOk();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_recovery_permission_expires_after_five_minutes(): void
    {
        [$user, , $codes] = $this->enable();
        $this->postJson('/api/logout')->assertOk();
        $this->login($user);
        $this->postJson('/api/two-factor/challenge', ['code' => $codes[0]])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('user.recent_recovery', true);

        $this->travel(5)->minutes();

        $this->postJson('/api/two-factor/manage', ['action' => 'disable', 'current_password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->getJson('/api/state')->assertJsonPath('user.recent_recovery', false)->assertJsonPath('user.two_factor', true);
    }

    public function test_a_login_from_the_demo_only_switches_accounts_after_verification(): void
    {
        [$user, , $codes] = $this->enable();
        $this->postJson('/api/logout')->assertOk();
        $demo = User::factory()->create(['demo' => true]);
        $this->actingAs($demo)->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('two_factor_required', true);
        $this->assertAuthenticatedAs($demo);

        $this->postJson('/api/two-factor/challenge', ['code' => $codes[0]])->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->postJson('/api/two-factor/setup', ['current_password' => 'password'])->assertUnprocessable();
    }

    public function test_expired_login_or_password_change_invalidates_the_challenge(): void
    {
        [$user, , $codes] = $this->enable();
        $this->postJson('/api/logout')->assertOk();
        $this->login($user);
        $this->travel(6)->minutes();
        $this->postJson('/api/two-factor/challenge', ['code' => $codes[0]])->assertUnprocessable();
        $this->login($user);
        $user->update(['password' => 'changed-password']);
        $this->postJson('/api/two-factor/challenge', ['code' => $codes[0]])->assertUnprocessable();
        $this->assertGuest();
    }

    public function test_sixth_attempt_after_five_invalid_codes_returns_429(): void
    {
        [$user, , $codes] = $this->enable();
        $this->postJson('/api/logout')->assertOk();
        $this->login($user);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/two-factor/challenge', ['code' => 'wrong'])->assertUnprocessable();
        }
        $this->postJson('/api/two-factor/challenge', ['code' => $codes[0]])->assertTooManyRequests();
        $this->assertGuest();
    }
}
