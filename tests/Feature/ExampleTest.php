<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_homepage_does_not_create_accounts_and_demo_access_can_be_disabled(): void
    {
        config(['app.preview' => false]);
        $this->withoutVite()->get('/')->assertOk()->assertSee('Familiehypotheek');
        $this->getJson('/api/state')->assertOk()->assertJsonPath('user', null)->assertJsonPath('preview', false)->assertJsonCount(0, 'loans');
        $this->postJson('/api/demo', ['role' => 'borrower'])->assertForbidden();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_demo_starts_on_request_and_logout_returns_to_a_guest_session(): void
    {
        config(['app.preview' => true]);
        $this->getJson('/api/state')->assertJsonPath('preview', true)->assertJsonPath('user', null);
        $this->assertDatabaseCount('users', 0);
        $this->postJson('/api/demo', ['role' => 'borrower'])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('user.name', 'Lars van Dijk')->assertJsonCount(2, 'loans');
        $this->postJson('/api/demo', ['role' => 'lender'])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('user.name', 'Jan van Dijk')->assertJsonCount(2, 'loans');
        $this->postJson('/api/logout')->assertOk();
        $this->getJson('/api/state')->assertJsonPath('preview', true)->assertJsonPath('user', null)->assertJsonCount(0, 'loans');
    }
}
