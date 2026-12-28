<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class PwaSessionTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_pwa_session_survives_browser_expiry_and_expires_after_seven_idle_days(): void
    {
        $this->travelTo('2026-07-12 12:00:00');
        config([
            'session.driver' => 'database',
            'session.lifetime' => 120,
            'session.lottery' => [1, 1],
        ]);
        $user = User::factory()->create();
        $credentials = ['email' => $user->email, 'password' => 'password'];
        $browserCookie = config('session.cookie');
        $pwaCookie = $browserCookie.'_pwa';
        $pwaLogin = $this->postJson('/api/pwa/login', $credentials)->assertOk()->getCookie($pwaCookie, false);
        $browserLogin = $this->postJson('/api/login', $credentials)->assertOk()->getCookie($browserCookie, false);
        $this->assertSame(now()->addDays(7)->timestamp, $pwaLogin->getExpiresTime());
        $this->assertSame('/api/pwa', $pwaLogin->getPath());
        $this->assertTrue($pwaLogin->isHttpOnly());
        $this->assertSame(now()->addHours(2)->timestamp, $browserLogin->getExpiresTime());

        $this->travel(3)->hours();
        $this->requestWithCookies('GET', '/api/state', [$browserCookie => $browserLogin->getValue()])
            ->assertOk()->assertJsonPath('user', null);
        $this->requestWithCookies('GET', '/api/pwa/state', [$pwaCookie => $pwaLogin->getValue()])
            ->assertOk()->assertJsonPath('user.email', $user->email);

        $this->travel(169)->hours();
        $this->requestWithCookies('GET', '/api/pwa/state', [$pwaCookie => $pwaLogin->getValue()])
            ->assertOk()->assertJsonPath('user', null);
    }

    public function test_pwa_login_requires_two_factor_and_logout_revokes_its_session(): void
    {
        $this->travelTo('2026-07-12 12:00:00');
        $authenticator = app(Google2FA::class);
        $secret = $authenticator->generateSecretKey();
        $user = User::factory()->create(['two_factor_secret' => $secret]);
        $loan = Loan::factory()->create(['owner_id' => $user->id]);
        $pwaCookie = config('session.cookie').'_pwa';
        $pending = $this->postJson('/api/pwa/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertJsonPath('two_factor_required', true)->getCookie($pwaCookie, false);
        $this->requestWithCookies('GET', '/api/pwa/state', [$pwaCookie => $pending->getValue()])
            ->assertOk()->assertJsonPath('user', null);

        $code = $authenticator->oathTotp($secret, intdiv(now()->timestamp, 30));
        $login = $this->requestWithCookies('POST', '/api/pwa/two-factor/challenge', [$pwaCookie => $pending->getValue()], ['code' => $code])
            ->assertOk()->getCookie($pwaCookie, false);
        $cookies = [$pwaCookie => $login->getValue()];
        $this->requestWithCookies('GET', '/api/state', $cookies)->assertOk()->assertJsonPath('user', null);
        $this->requestWithCookies('GET', "/api/pwa/loans/$loan->id/documents/jaar?year=2026", $cookies)
            ->assertDownload();

        $this->requestWithCookies('POST', '/api/pwa/logout', $cookies)->assertOk();
        $this->requestWithCookies('GET', '/api/pwa/state', $cookies)->assertOk()->assertJsonPath('user', null);
    }

    /**
     * @param  array<string, string>  $cookies
     * @param  array<string, string>  $data
     */
    private function requestWithCookies(string $method, string $url, array $cookies, array $data = []): TestResponse
    {
        Auth::forgetGuards();
        app()->forgetInstance('session.store');
        app('session')->forgetDrivers();

        return $this->call($method, $url, $data, $cookies, [], ['HTTP_ACCEPT' => 'application/json']);
    }
}
