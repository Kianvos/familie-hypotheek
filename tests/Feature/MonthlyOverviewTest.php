<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\User;
use App\Services\LoanLedger;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class MonthlyOverviewTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_the_gift_document_contains_only_gift_data_and_the_loan_reports_keep_out_gifts(): void
    {
        $this->travelTo('2026-06-02');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'automatic' => false]);
        $loan->entries()->create(['kind' => 'gift', 'date' => '2026-05-01', 'amount' => 30000, 'note' => 'Privégift']);
        $loan->entries()->create(['kind' => 'payment', 'date' => '2026-05-01', 'period' => '2026-04', 'amount' => 130000, 'interest' => 30000]);
        $views = [];
        view()->composer('document', function ($view) use (&$views) {
            $views[$view->getData()['type']] = $view->getData();
        });
        $this->actingAs($user);
        foreach (['jaar', 'betalingen', 'schenkingen'] as $type) {
            $this->get("/api/loans/$loan->id/documents/$type?year=2026")->assertOk();
        }
        foreach (['jaar', 'betalingen'] as $type) {
            $this->assertArrayNotHasKey('giftRows', $views[$type]);
            $this->assertSame(['payment'], $views[$type]['rows']->pluck('kind')->all());
            $this->view('document', $views[$type])->assertDontSee('Privégift')->assertDontSee('Schenking')->assertSee('Betaalde rente');
        }
        $this->assertArrayNotHasKey('paidInterest', $views['schenkingen']);
        $this->view('document', $views['schenkingen'])->assertSee('Privégift')->assertDontSee('Hoofdsom')->assertDontSee('rente');
    }

    public function test_due_day_and_an_early_partial_then_complete_gift_are_independent_of_the_payment(): void
    {
        $this->travelTo('2026-04-15');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'automatic' => false]);
        $url = "/api/loans/$loan->id/entries";
        $this->actingAs($user)->getJson('/api/state')
            ->assertJsonPath('loans.0.schedule.0.date', '2026-05-01')
            ->assertJsonPath('loans.0.schedule.0.payment_status', 'scheduled');
        $gift = ['kind' => 'gift', 'amount' => 13500, 'date' => '2026-04-12', 'gift_period' => '2026-04'];
        $this->postJson($url, $gift)->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.gifted', 13500)
            ->assertJsonPath('loans.0.schedule.0.gift_target', 30000)
            ->assertJsonPath('loans.0.schedule.0.payment_status', 'scheduled');
        $this->travelTo('2026-05-01');
        $this->postJson($url, [...$gift, 'amount' => 16500])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.gifted', 30000)
            ->assertJsonPath('loans.0.schedule.0.payment_status', 'open');
        $this->postJson($url, ['kind' => 'payment', 'period' => '2026-04', 'amount' => 130000, 'interest' => 30000, 'date' => '2026-05-01'])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.payment_status', 'paid')
            ->assertJsonCount(2, 'loans.0.schedule.0.gifts')->assertJsonPath('loans.0.agreed', 30000)
            ->assertJsonPath('loans.0.given', 30000)->assertJsonPath('loans.0.balance', 11900000);
        $report = app(LoanLedger::class)->report($loan->fresh(), 2026);
        $this->assertSame(['payment'], $report['rows']->pluck('kind')->all());
        $this->assertArrayNotHasKey('gifts', $report);
        $this->assertSame(30000, $report['paidInterest']);
    }

    public function test_automatic_distribution_in_cents_respects_assigned_months_across_years_and_confirmation(): void
    {
        $this->travelTo('2027-02-05');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'start' => '2026-12-01']);
        $url = "/api/loans/$loan->id/entries";
        $gift = ['kind' => 'gift', 'amount' => 42001, 'date' => '2027-02-02'];
        $this->actingAs($user)->postJson($url, $gift)->assertOk();
        $state = $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.payment_status', 'review')
            ->assertJsonPath('loans.0.schedule.0.gifted', 30000)->assertJsonPath('loans.0.schedule.1.gifted', 12001);
        $this->postJson("/api/loans/$loan->id/confirm", ['ids' => [$state->json('loans.0.schedule.0.payment_id')]])->assertOk();
        $id = $this->postJson($url, [...$gift, 'amount' => 15000, 'gift_period' => '2026-12'])->assertOk()->json('id');
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.payment_status', 'paid')
            ->assertJsonPath('loans.0.schedule.0.gifted', 30000)->assertJsonPath('loans.0.schedule.1.gifted', 27001);
        $this->patchJson("$url/$id/gift-period", ['gift_period' => '2027-04'])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.1.gifted', 12001)
            ->assertJsonPath('loans.0.schedule.4.gifted', 15000);
        $this->patchJson("$url/$id/gift-period", ['gift_period' => null])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.1.gifted', 27001)
            ->assertJsonPath('loans.0.schedule.4.gifted', 0);
        $this->patchJson("$url/$id/gift-period", ['gift_period' => '2026-11'])->assertUnprocessable();
        $this->actingAs(User::factory()->create())->patchJson("$url/$id/gift-period", ['gift_period' => null])->assertNotFound();
    }

    public function test_an_automatic_gift_spills_into_future_months_across_the_year_boundary(): void
    {
        $this->travelTo('2026-12-20');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'start' => '2026-12-01', 'automatic' => false]);
        $giftId = $this->actingAs($user)->postJson("/api/loans/$loan->id/entries", [
            'kind' => 'gift', 'amount' => 65001, 'date' => '2026-12-19',
        ])->assertOk()->json('id');

        $this->getJson('/api/state')->assertOk()
            ->assertJsonPath('loans.0.schedule.0.period', '2026-12')
            ->assertJsonPath('loans.0.schedule.0.gifts', [['id' => $giftId, 'amount' => 30000]])
            ->assertJsonPath('loans.0.schedule.1.period', '2027-01')
            ->assertJsonPath('loans.0.schedule.1.gifts', [['id' => $giftId, 'amount' => 29750]])
            ->assertJsonPath('loans.0.schedule.2.period', '2027-02')
            ->assertJsonPath('loans.0.schedule.2.gifts', [['id' => $giftId, 'amount' => 5251]])
            ->assertJsonPath('loans.0.schedule.3.gifted', 0)
            ->assertJsonPath('loans.0.entries.0.date', '2026-12-19')
            ->assertJsonPath('loans.0.entries.0.amount', 65001);
    }

    public function test_bank_parts_cannot_have_gifts_or_gift_documents(): void
    {
        $this->travelTo('2026-04-15');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'kind' => 'bank', 'gift_mode' => 'none']);
        $this->actingAs($user)->postJson("/api/loans/$loan->id/entries", ['kind' => 'gift', 'amount' => 123, 'date' => '2026-04-01'])->assertUnprocessable();
        $this->get("/api/loans/$loan->id/documents/schenkingen")->assertNotFound();
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.gift_target', 0);
    }
}
