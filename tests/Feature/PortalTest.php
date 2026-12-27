<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PortalTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_one_time_invitation_allows_family_loan_only_and_can_be_revoked(): void
    {
        $this->travelTo('2026-05-02');
        [$owner,$father,$partner] = User::factory(3)->create();
        $family = Loan::factory()->create(['owner_id' => $owner->id]);
        $bank = Loan::factory()->create(['owner_id' => $owner->id, 'kind' => 'bank', 'name' => 'Prive']);
        $lender = $family->participants->firstWhere('role', 'lender');
        $url = "/api/loans/$family->id/access";
        $code = $this->actingAs($owner)->postJson($url, ['action' => 'invite', 'participant' => $lender->id])->assertOk()->json('code');
        $this->postJson("/api/loans/$bank->id/access", ['action' => 'invite', 'participant' => $bank->participants->firstWhere('role', 'lender')->id])->assertForbidden();
        $this->actingAs($father)->postJson('/api/join', ['code' => $code])->assertOk()->assertJsonPath('role', 'lender');
        $this->getJson('/api/state')->assertJsonCount(1, 'loans')->assertJsonPath('loans.0.id', $family->id)->assertDontSee('Prive');
        $this->getJson("/api/loans/$bank->id/documents/jaar")->assertNotFound();
        $this->postJson("/api/loans/$bank->id/entries", ['kind' => 'extra', 'amount' => 1000, 'date' => '2026-05-01'])->assertNotFound();
        $this->postJson("/api/loans/$family->id/entries", ['kind' => 'gift', 'amount' => 5000, 'date' => '2026-05-01'])->assertOk();
        $this->actingAs($partner)->postJson('/api/join', ['code' => $code])->assertUnprocessable();
        $this->actingAs($owner)->getJson('/api/state')->assertJsonPath('loans.0.given', 5000);
        $this->postJson($url, ['action' => 'revoke', 'participant' => $lender->id])->assertOk();
        $this->actingAs($father)->getJson('/api/state')->assertJsonCount(0, 'loans');
    }

    public function test_registration_login_and_lender_manages_two_couples(): void
    {
        $data = ['name' => 'Marie', 'role' => 'lender', 'email' => 'm@example.com', 'password' => 'Huisboek-test-12'];
        $this->postJson('/api/loans', [])->assertUnauthorized();
        $this->postJson('/api/register', $data)->assertOk();
        $this->postJson('/api/logout')->assertOk();
        $this->postJson('/api/login', $data)->assertOk();
        $loan = ['name' => 'Lening A', 'kind' => 'family', 'role' => 'lender', 'borrowers' => ['Sam', 'Jo'], 'lenders' => ['Marie', 'Ilse'],
            'principal' => 1500000, 'initial_draw' => 1500000, 'months' => 360, 'start' => '2026-04-01', 'day' => 1, 'arrears' => true,
            'method' => 'annuity', 'automatic' => false, 'gift_mode' => 'interest', 'rate' => 320, 'share' => 50, 'purpose' => 'Aankoop woning'];
        $this->postJson('/api/loans', $loan)->assertOk();
        $this->postJson('/api/loans', [...$loan, 'name' => 'Lening B', 'borrowers' => ['Lisa', 'Daan']])->assertOk();
        $this->postJson('/api/loans', [...$loan, 'kind' => 'bank'])->assertUnprocessable();
        $this->getJson('/api/state')->assertJsonCount(2, 'loans')->assertJsonCount(4, 'loans.0.participants')->assertJsonPath('loans.1.role', 'lender');
    }

    public function test_download_year_statement_is_a_pdf(): void
    {
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id]);
        $response = $this->actingAs($user)->get("/api/loans/$loan->id/documents/jaar?year=2026")->assertOk()
            ->assertDownload('woning-jaaroverzicht-2026.pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }
}
