<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\User;
use App\Services\LoanLedger;
use App\Services\Timeline;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_monthly_balances_use_booking_dates_and_keep_depot_modes_and_loan_parts_separate(): void
    {
        $this->travelTo('2026-07-12');
        $user = User::factory()->create();
        $family = Loan::factory()->create(['owner_id' => $user->id, 'initial_draw' => 10000000, 'automatic' => false]);
        $bank = Loan::factory()->create(['owner_id' => $user->id, 'kind' => 'bank', 'initial_draw' => 10000000, 'depot_mode' => 'full', 'automatic' => false]);
        Loan::factory()->create(['owner_id' => $user->id, 'start' => '2026-07-20']);
        $family->entries()->createMany([
            ['kind' => 'payment', 'date' => '2026-05-01', 'period' => '2026-04', 'amount' => 130000, 'interest' => 30000, 'confirmed' => false],
            ['kind' => 'gift', 'date' => '2026-05-04', 'amount' => 30000],
            ['kind' => 'extra', 'date' => '2026-07-02', 'amount' => 200000],
            ['kind' => 'extra', 'date' => '2026-07-03', 'amount' => 100000],
            ['kind' => 'draw', 'date' => '2026-07-12', 'amount' => 500000],
        ]);
        $bank->entries()->create(['kind' => 'draw', 'date' => '2026-05-17', 'amount' => 500000]);

        $this->actingAs($user)->getJson('/api/state')->assertOk()
            ->assertJsonPath('loans.0.balance_history', [
                ['period' => '2026-04', 'balance' => 10000000, 'extra' => 0, 'draw' => 0],
                ['period' => '2026-05', 'balance' => 9900000, 'extra' => 0, 'draw' => 0],
                ['period' => '2026-06', 'balance' => 9900000, 'extra' => 0, 'draw' => 0],
                ['period' => '2026-07', 'balance' => 10100000, 'extra' => 300000, 'draw' => 500000],
            ])
            ->assertJsonPath('loans.0.balance', 10100000)
            ->assertJsonPath('loans.1.balance_history.1.draw', 500000)
            ->assertJsonPath('loans.1.balance_history.3.balance', 12000000)
            ->assertJsonPath('loans.2.balance_history', []);
    }

    public function test_extra_payment_affects_closing_balance_first_and_then_the_next_full_interest_month(): void
    {
        $this->travelTo('2026-05-15');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id]);
        $this->actingAs($user)->postJson("/api/loans/$loan->id/entries",
            ['kind' => 'extra', 'date' => '2026-05-15', 'amount' => 500000])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.balance', 11400000)
            ->assertJsonPath('loans.0.schedule.1.period', '2026-05')
            ->assertJsonPath('loans.0.schedule.1.date', '2026-06-01')
            ->assertJsonPath('loans.0.schedule.1.interest', 29750)
            ->assertJsonPath('loans.0.schedule.1.balance', 11300000)
            ->assertJsonPath('loans.0.schedule.2.interest', 28250)
            ->assertJsonPath('loans.0.schedule.2.amount', 124013);
        $this->travelTo('2026-07-01');
        $this->getJson('/api/state')->assertJsonPath('loans.0.entries.0.amount', 124013)
            ->assertJsonPath('loans.0.balance', 11204237);
    }

    public function test_december_payment_is_reported_in_january_and_removed_booking_does_not_return(): void
    {
        $this->travelTo('2027-01-02');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'start' => '2026-12-01']);
        $id = $this->actingAs($user)->getJson('/api/state')->assertJsonPath('loans.0.entries.0.period', '2026-12')
            ->json('loans.0.entries.0.id');
        $this->postJson("/api/loans/$loan->id/confirm", ['ids' => [$id]])->assertOk();
        $this->assertSame(0, app(LoanLedger::class)->report($loan->fresh(), 2026)['paidInterest']);
        $this->assertSame(30000, app(LoanLedger::class)->report($loan->fresh(), 2027)['paidInterest']);
        $this->deleteJson("/api/loans/$loan->id/entries/$id")->assertOk();
        $this->getJson('/api/state')->assertJsonCount(0, 'loans.0.entries');
    }

    public function test_switching_to_manual_preserves_previous_gift_amount_and_can_resume_later(): void
    {
        $this->travelTo('2026-05-03');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id]);
        $details = [...$loan->only(['name', 'purpose', 'day', 'arrears']), 'share' => 50, 'automatic' => false,
            'gift_mode' => 'none', 'borrowers' => ['Iris'], 'lenders' => ['Paul']];
        $this->actingAs($user)->postJson("/api/loans/$loan->id", $details)->assertOk();
        $this->travelTo('2026-06-15');
        $this->getJson('/api/state')->assertJsonCount(1, 'loans.0.entries')->assertJsonPath('loans.0.agreed', 30000);
        $this->postJson("/api/loans/$loan->id", [...$details, 'automatic' => true, 'catch_up' => true])->assertOk();
        $this->getJson('/api/state')->assertJsonCount(2, 'loans.0.entries')->assertJsonPath('loans.0.agreed', 30000);
        $this->postJson("/api/loans/$loan->id", [...$details, 'retroactive' => true, 'gift_mode' => 'both'])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.agreed', 259750);
    }

    public function test_april_is_registered_on_may_first_without_duplicates_and_only_confirmed_interest_is_reported(): void
    {
        $this->travelTo('2026-04-30 23:59:59');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id]);
        $this->actingAs($user)->getJson('/api/state')->assertOk()->assertJsonCount(0, 'loans.0.entries');
        $this->travelTo('2026-05-01 00:01');
        $state = $this->getJson('/api/state')->assertOk()->assertJsonPath('loans.0.entries.0.period', '2026-04')
            ->assertJsonPath('loans.0.entries.0.interest', 30000)->assertJsonPath('loans.0.entries.0.date', '2026-05-01')
            ->assertJsonPath('loans.0.balance', 11900000);
        $this->getJson('/api/state')->assertJsonCount(1, 'loans.0.entries');
        $ledger = app(LoanLedger::class);
        $this->assertSame(0, $ledger->report($loan->fresh(), 2026)['paidInterest']);
        $this->postJson("/api/loans/$loan->id/confirm", ['ids' => [$state->json('loans.0.entries.0.id')]])->assertOk();
        $this->assertSame(30000, $ledger->report($loan->fresh(), 2026)['paidInterest']);
        $this->travelTo('2026-08-01');
        $this->getJson('/api/state')->assertJsonCount(4, 'loans.0.entries');
    }

    public function test_manual_extra_gift_and_duplicate_term(): void
    {
        $this->travelTo('2026-06-08');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'automatic' => false, 'gift_mode' => 'both']);
        $url = "/api/loans/$loan->id/entries";
        $this->actingAs($user)->getJson('/api/state')->assertJsonCount(0, 'loans.0.entries');
        $payment = ['kind' => 'payment', 'period' => '2026-04', 'date' => '2026-05-01', 'amount' => 130000, 'interest' => 30000];
        $this->postJson($url, $payment)->assertOk();
        $this->postJson($url, $payment)->assertUnprocessable();
        $this->postJson($url, ['kind' => 'gift', 'date' => '2026-05-03', 'amount' => 20000])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.agreed', 130000)->assertJsonPath('loans.0.given', 20000)->assertJsonPath('loans.0.balance', 11900000);
        $this->postJson($url, ['kind' => 'extra', 'date' => '2026-05-03', 'amount' => 200000])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.balance', 11700000)->assertJsonPath('loans.0.agreed', 330000);
        $this->postJson($url, ['kind' => 'extra', 'date' => '2026-05-03', 'amount' => 12000000])->assertUnprocessable();
    }

    public function test_rate_changes_pause_and_end_of_month(): void
    {
        $this->travelTo('2026-01-20');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'start' => '2026-01-01', 'day' => 31, 'method' => 'annuity']);
        $request = ['rate' => 400, 'months' => 60, 'pause' => 2, 'apply' => false];
        $url = "/api/loans/$loan->id/change";
        $this->actingAs($user)->postJson($url, $request)->assertOk()->assertJsonPath('next.date', '2026-02-28')
            ->assertJsonPath('next.amount', 40000)->assertJsonPath('after.period', '2026-03');
        $this->assertNull($loan->fresh()->changes);
        $request['apply'] = true;
        $this->postJson($url, $request)->assertOk();
        $rows = app(Timeline::class)->schedule($loan->fresh());
        $this->assertCount(60, $rows);
        $this->assertSame(0, $rows[59]['balance']);
        $this->assertSame(12000000, array_sum(array_column($rows, 'amount')) - array_sum(array_column($rows, 'interest')));
    }
}
