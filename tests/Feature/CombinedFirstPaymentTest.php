<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\User;
use App\Services\LoanLedger;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class CombinedFirstPaymentTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_switching_the_first_payment_reprices_existing_estimates_and_can_be_reversed(): void
    {
        $this->travelTo('2026-09-01');
        $user = User::factory()->create();
        $loan = Loan::factory()->create([
            'owner_id' => $user->id, 'kind' => 'bank', 'method' => 'annuity', 'gift_mode' => 'none',
            'principal' => 18000000, 'rate' => 300, 'months' => 360, 'start' => '2026-04-25',
            'depot_mode' => 'full', 'depot_settlement' => 'next', 'depot_rate' => 240, 'initial_draw' => 3000000,
            'arrears' => false, 'day' => 31, 'auto_from' => '2026-04-25',
        ]);
        $loan->entries()->createMany([
            ['kind' => 'draw', 'date' => '2026-04-25', 'amount' => 150000],
            ['kind' => 'draw', 'date' => '2026-06-11', 'amount' => 3000000],
            ['kind' => 'draw', 'date' => '2026-07-16', 'amount' => 1500000],
        ]);
        $url = "/api/loans/$loan->id";
        $details = [...$loan->only(['name', 'purpose', 'day', 'arrears', 'gift_mode', 'automatic']),
            'share' => 50, 'borrowers' => ['Iris'], 'lenders' => ['Paul']];
        $may = $this->actingAs($user)->getJson('/api/state')->assertOk()
            ->assertJsonPath('loans.0.combine_first_payment', false)
            ->assertJsonPath('loans.0.schedule.2.net_amount', 46177)
            ->assertJsonPath('loans.0.schedule.3.net_amount', 50130)
            ->assertJsonPath('loans.0.schedule.4.net_amount', 53685)
            ->json('loans.0.schedule.1.payment_id');

        $this->postJson($url, [...$details, 'combine_first_payment' => true])->assertOk();
        $this->assertDatabaseMissing('entries', ['loan_id' => $loan->id, 'period' => '2026-04']);
        $this->assertDatabaseHas('entries', ['id' => $may, 'amount' => 84889, 'interest' => 54000, 'depot_credit' => 0]);
        $state = $this->getJson('/api/state')->assertOk()
            ->assertJsonPath('loans.0.combine_first_payment', true)
            ->assertJsonCount(361, 'loans.0.schedule')
            ->assertJsonCount(7, 'loans.0.entries')
            ->assertJsonPath('loans.0.balance_history.0.balance', 18000000)
            ->assertJsonPath('loans.0.balance_history.1.balance', 17969111)
            ->assertJsonPath('loans.0.schedule.0.payment_status', 'none')
            ->assertJsonPath('loans.0.schedule.0.carried_interest', 9000)
            ->assertJsonPath('loans.0.schedule.0.depot_earned', 5940)
            ->assertJsonPath('loans.0.schedule.0.settles_at', '2026-06-30')
            ->assertJsonPath('loans.0.schedule.1.depot_balance', 14885652)
            ->assertJsonPath('loans.0.schedule.1.net_amount', 84889)
            ->assertJsonPath('loans.0.schedule.2.depot_credit', 35652)
            ->assertJsonPath('loans.0.schedule.2.net_amount', 40237)
            ->assertJsonPath('loans.0.schedule.3.net_amount', 50118)
            ->assertJsonPath('loans.0.schedule.4.net_amount', 53637)
            ->assertJsonPath('loans.0.schedule.360.date', '2056-04-30')
            ->assertJsonPath('loans.0.schedule.360.balance', 0);

        $this->postJson($url, [...$details, 'combine_first_payment' => false])->assertOk();
        $this->assertDatabaseHas('entries', ['loan_id' => $loan->id, 'period' => '2026-04', 'amount' => 39889]);
        $this->getJson('/api/state')->assertJsonCount(360, 'loans.0.schedule')
            ->assertJsonPath('loans.0.schedule.2.net_amount', 46177)
            ->assertJsonPath('loans.0.schedule.4.net_amount', 53685);

        $this->postJson($url, [...$details, 'combine_first_payment' => true])->assertOk();
        $this->postJson("$url/confirm", ['ids' => [$may, $state->json('loans.0.schedule.2.payment_id')]])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.1.depot_balance', 14885652)
            ->assertJsonPath('loans.0.schedule.2.depot_earned', 25771)
            ->assertJsonPath('loans.0.schedule.3.net_amount', 50118);
        $report = app(LoanLedger::class)->report($loan->fresh(), 2026);
        $this->assertSame(35652, $report['depotCredit']);
        $this->assertSame(125126, $report['netInstalments']);
    }

    public function test_changing_the_payment_day_moves_only_unverified_estimates_that_are_already_due(): void
    {
        $this->travelTo('2026-07-10');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'start' => '2026-04-16', 'arrears' => false]);
        $url = "/api/loans/$loan->id";
        $june = $this->actingAs($user)->getJson('/api/state')->json('loans.0.schedule.2.payment_id');
        $this->postJson("$url/confirm", ['ids' => [$june]])->assertOk();
        $this->postJson($url, [...$loan->only(['name', 'purpose', 'arrears', 'gift_mode', 'automatic']),
            'share' => 50, 'borrowers' => ['Iris'], 'lenders' => ['Paul'], 'day' => 31, 'combine_first_payment' => true])
            ->assertOk();

        $this->assertDatabaseHas('entries', ['loan_id' => $loan->id, 'period' => '2026-05', 'date' => '2026-05-31', 'amount' => 145000]);
        $this->assertDatabaseHas('entries', ['id' => $june, 'date' => '2026-06-01', 'confirmed' => true, 'amount' => 129500]);
        $this->assertDatabaseMissing('entries', ['loan_id' => $loan->id, 'period' => '2026-07']);
        $this->travelTo('2026-07-31');
        $this->getJson('/api/state')->assertJsonCount(3, 'loans.0.entries')
            ->assertJsonPath('loans.0.entries.0.date', '2026-07-31');
    }

    public function test_direct_credit_includes_the_leap_day_and_the_final_month_allows_draws(): void
    {
        $this->travelTo('2028-04-01');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'start' => '2028-02-28',
            'combine_first_payment' => true, 'months' => 1, 'arrears' => false, 'day' => 31,
            'depot_mode' => 'full', 'depot_rate' => 240, 'initial_draw' => 6000000, 'automatic' => false]);
        $url = "/api/loans/$loan->id";
        $this->actingAs($user)->getJson('/api/state')
            ->assertJsonPath('loans.0.schedule.0.net_amount', 0)
            ->assertJsonPath('loans.0.schedule.1.interest', 32000)
            ->assertJsonPath('loans.0.schedule.1.depot_credit', 12800);
        $draw = ['kind' => 'draw', 'amount' => 150000];
        $this->postJson("$url/entries", [...$draw, 'date' => '2028-03-31'])->assertOk();
        $this->get("$url/documents/schema")->assertOk()->assertDownload('woning-aflossingsschema.pdf');
        $this->postJson("$url/entries", [...$draw, 'date' => '2028-04-01'])->assertUnprocessable();
        $this->postJson($url, [...$loan->only(['name', 'purpose', 'day', 'arrears', 'gift_mode', 'automatic']),
            'share' => 50, 'borrowers' => ['Iris'], 'lenders' => ['Paul'], 'combine_first_payment' => false])
            ->assertUnprocessable();
        $this->assertTrue($loan->refresh()->combine_first_payment);
    }

    public function test_a_start_on_the_first_day_does_not_defer_a_full_payment(): void
    {
        $this->travelTo('2026-04-30');
        $user = User::factory()->create();
        Loan::factory()->create(['owner_id' => $user->id, 'combine_first_payment' => true,
            'start' => '2026-04-01', 'arrears' => false, 'day' => 31]);

        $this->actingAs($user)->getJson('/api/state')->assertOk()
            ->assertJsonPath('loans.0.combine_first_payment', false)
            ->assertJsonCount(120, 'loans.0.schedule')
            ->assertJsonPath('loans.0.schedule.0.payment_status', 'review')
            ->assertJsonPath('loans.0.schedule.0.amount', 130000);
    }

    public function test_a_partial_month_without_a_depot_is_interest_only_and_respects_the_payment_lag(): void
    {
        $this->travelTo('2027-02-01');
        $user = User::factory()->create();
        $id = $this->actingAs($user)->postJson('/api/loans', [
            'name' => 'Woning', 'kind' => 'bank', 'purpose' => 'Aankoop', 'role' => 'borrower',
            'share' => 50, 'borrowers' => ['Iris'], 'lenders' => ['Bank'], 'gift_mode' => 'none',
            'principal' => 12000000, 'initial_draw' => 12000000, 'rate' => 300, 'months' => 120,
            'method' => 'linear', 'start' => '2026-12-29', 'day' => 1, 'arrears' => true,
            'automatic' => true, 'combine_first_payment' => true,
        ])->assertOk()->json('id');

        $this->getJson('/api/state')->assertJsonCount(1, 'loans.0.entries')
            ->assertJsonPath('loans.0.entries.0.date', '2027-02-01')
            ->assertJsonPath('loans.0.entries.0.interest', 33000)
            ->assertJsonPath('loans.0.entries.0.amount', 133000)
            ->assertJsonPath('loans.0.balance', 11900000);
        $this->postJson("/api/loans/$id/entries", ['kind' => 'payment', 'date' => '2026-12-31',
            'period' => '2026-12', 'amount' => 3000, 'interest' => 3000])->assertUnprocessable();
    }

    public function test_enabling_the_option_does_not_remove_a_verified_first_payment(): void
    {
        $this->travelTo('2026-06-01');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'start' => '2026-04-28']);
        $url = "/api/loans/$loan->id";
        $id = $this->actingAs($user)->getJson('/api/state')->json('loans.0.schedule.0.payment_id');
        $this->postJson("$url/confirm", ['ids' => [$id]])->assertOk();

        $this->postJson($url, [...$loan->only(['name', 'purpose', 'day', 'arrears', 'gift_mode', 'automatic']),
            'share' => 50, 'borrowers' => ['Iris'], 'lenders' => ['Paul'], 'combine_first_payment' => true])
            ->assertUnprocessable();
        $this->assertFalse($loan->refresh()->combine_first_payment);
        $this->assertDatabaseHas('entries', ['id' => $id, 'confirmed' => true, 'amount' => 130000]);
    }
}
