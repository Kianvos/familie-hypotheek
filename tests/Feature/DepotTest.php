<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\User;
use App\Services\LoanLedger;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class DepotTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_month_end_credit_earns_interest_until_it_reduces_the_following_payment_once(): void
    {
        $this->travelTo('2026-04-30');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'kind' => 'bank', 'depot_mode' => 'full',
            'depot_settlement' => 'next', 'depot_rate' => 240, 'initial_draw' => 6000000,
            'gift_mode' => 'none', 'arrears' => false, 'day' => 31]);

        $this->actingAs($user)->getJson('/api/state')->assertOk()
            ->assertJsonPath('loans.0.depot_remaining', 6012000)
            ->assertJsonPath('loans.0.entries.0.net_amount', 130000)
            ->assertJsonPath('loans.0.schedule.1.depot_credit', 12000)
            ->assertJsonPath('loans.0.schedule.1.depot_earned', 12024)
            ->assertJsonPath('loans.0.schedule.1.net_amount', 117750);

        $this->travelTo('2026-05-30');
        $this->getJson('/api/state')->assertJsonPath('loans.0.depot_held', 12000);
        $this->travelTo('2026-05-31');
        $id = $this->getJson('/api/state')->assertJsonPath('loans.0.depot_remaining', 6012024)
            ->assertJsonPath('loans.0.balance', 11800000)
            ->assertJsonPath('loans.0.entries.0.net_amount', 117750)->json('loans.0.entries.0.id');
        $this->postJson("/api/loans/$loan->id/confirm", ['ids' => [$id]])->assertOk();
        $report = app(LoanLedger::class)->report($loan->fresh(), 2026);
        $this->assertSame(117750, $report['netInstalments']);
        $this->assertSame(100000, $report['repaid']);
        $this->assertSame(29750, $report['paidInterest']);
        $this->assertSame(12024, $report['heldCredit']);
    }

    public function test_deferred_interest_rounds_each_draw_and_is_carried_across_year_end(): void
    {
        $this->travelTo('2027-01-03');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'depot_mode' => 'full', 'depot_settlement' => 'next',
            'depot_rate' => 240, 'initial_draw' => 5999700, 'start' => '2026-12-01', 'arrears' => false, 'day' => 31]);
        $this->actingAs($user)->postJson("/api/loans/$loan->id/entries", ['kind' => 'draw', 'date' => '2026-12-01', 'amount' => 1000200])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.depot_available', 5000100)
            ->assertJsonPath('loans.0.depot_held', 10001)
            ->assertJsonPath('loans.0.depot_remaining', 5010101)
            ->assertJsonPath('loans.0.schedule.1.depot_credit', 10001);
    }

    public function test_depot_years_carry_over_withdrawals_but_report_interest_on_the_confirmation_payment_date(): void
    {
        $this->travelTo('2027-01-03');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'initial_draw' => 6000000,
            'start' => '2026-12-01', 'method' => 'interest', 'automatic' => false]);
        $url = "/api/loans/$loan->id";
        $this->actingAs($user);
        foreach (['2026-12-01', '2026-12-31', '2027-01-02'] as $date) {
            $this->postJson("$url/entries", ['kind' => 'draw', 'date' => $date, 'amount' => 1240000])->assertOk();
        }
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.interest', 18200)
            ->assertJsonPath('loans.0.schedule.0.depot_balance', 3520000);
        $this->postJson("$url/entries", ['kind' => 'payment', 'date' => '2027-01-02', 'period' => '2026-12',
            'amount' => 18200, 'interest' => 18200])->assertOk();
        $ledger = app(LoanLedger::class);
        $previous = $ledger->report($loan->fresh(), 2026);
        $current = $ledger->report($loan->fresh(), 2027);
        $this->assertSame(0, $previous['paidInterest']);
        $this->assertSame(18200, $current['paidInterest']);
        $this->assertSame(3520000, $current['depotOpening']);
        $this->assertSame($previous['closing'], $current['opening']);
        $this->get("$url/documents/depot?year=2027")->assertOk()->assertDownload('woning-bouwdepotoverzicht-2027.pdf');
        $this->actingAs(User::factory()->create())->getJson("$url/documents/depot?year=2027")->assertNotFound();
    }

    public function test_a_family_draw_counts_from_its_value_date_and_corrections_only_reprice_unconfirmed_terms(): void
    {
        $this->travelTo('2026-05-01');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'initial_draw' => 6000000, 'method' => 'interest']);
        $url = "/api/loans/$loan->id/entries";
        $payment = $this->actingAs($user)->getJson('/api/state')
            ->assertJsonPath('loans.0.schedule.0.interest', 15000)->json('loans.0.schedule.0.payment_id');
        $draw = ['kind' => 'draw', 'amount' => 2400000, 'date' => '2026-04-16', 'note' => 'Keuken'];
        $id = $this->postJson($url, $draw)->assertOk()->json('id');
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.interest', 18000)
            ->assertJsonPath('loans.0.schedule.0.payment_id', $payment)
            ->assertJsonPath('loans.0.schedule.1.interest', 21000)
            ->assertJsonPath('loans.0.balance', 8400000)
            ->assertJsonPath('loans.0.depot_remaining', 3600000);
        $this->patchJson("$url/$id", [...$draw, 'date' => '2026-04-30'])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.interest', 15200);
        $this->postJson("/api/loans/$loan->id/confirm", ['ids' => [$payment]])->assertOk();
        $this->patchJson("$url/$id", [...$draw, 'date' => '2026-04-01'])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.interest', 15200)
            ->assertJsonPath('loans.0.schedule.0.calculated_interest', 21000);
        $this->postJson($url, [...$draw, 'amount' => 3600001])->assertUnprocessable();
        $this->postJson($url, [...$draw, 'date' => '2026-05-02'])->assertUnprocessable();
        $this->postJson($url, [...$draw, 'date' => '2026-03-31'])->assertUnprocessable();
        $report = app(LoanLedger::class)->report($loan->fresh(), 2026);
        $this->assertSame(15200, $report['paidInterest']);
        $this->assertSame(8400000, $report['draws']);
        $this->assertSame(8400000, $report['closing']);
    }

    public function test_full_debt_credit_and_actual_payments_are_independent_for_multiple_private_bank_parts(): void
    {
        $this->travelTo('2026-05-03');
        $user = User::factory()->create();
        $lender = User::factory()->create(['role' => 'lender']);
        $bank = ['owner_id' => $user->id, 'kind' => 'bank', 'depot_mode' => 'full', 'depot_rate' => 240, 'initial_draw' => 6000000, 'gift_mode' => 'none', 'method' => 'interest'];
        $loan = Loan::factory()->create($bank);
        $second = Loan::factory()->create([...$bank, 'initial_draw' => 9000000]);
        $family = Loan::factory()->create(['owner_id' => $user->id]);
        $family->participants()->where('role', 'lender')->update(['user_id' => $lender->id]);
        $url = "/api/loans/$loan->id/entries";
        $draw = ['kind' => 'draw', 'amount' => 2400000, 'date' => '2026-04-16'];
        $this->actingAs($user)->postJson($url, $draw)->assertOk();
        $id = $this->getJson('/api/state')->assertJsonPath('loans.0.balance', 12000000)
            ->assertJsonPath('loans.0.depot_remaining', 3600000)
            ->assertJsonPath('loans.0.schedule.0.interest', 30000)
            ->assertJsonPath('loans.0.schedule.0.calculated_credit', 9600)
            ->assertJsonPath('loans.0.schedule.0.net_amount', 20400)
            ->assertJsonPath('loans.0.schedule.1.calculated_credit', 7200)
            ->assertJsonPath('loans.1.id', $second->id)
            ->assertJsonPath('loans.1.depot_remaining', 3000000)
            ->assertJsonPath('loans.1.schedule.0.calculated_credit', 6000)
            ->json('loans.0.schedule.0.payment_id');
        $this->assertSame(0, app(LoanLedger::class)->report($loan->fresh(), 2026)['depotCredit']);
        $this->patchJson("$url/$id", ['kind' => 'payment', 'period' => '2026-04', 'date' => '2026-05-02', 'amount' => 30100, 'interest' => 30100, 'depot_credit' => 9650])->assertOk();
        $report = app(LoanLedger::class)->report($loan->fresh(), 2026);
        $this->assertSame(30100, $report['paidInterest']);
        $this->assertSame(9650, $report['depotCredit']);
        $this->assertSame(20450, $report['netInstalments']);
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.net_amount', 20450);
        $this->assertSame(12000000, $report['draws']);
        $this->assertSame(12000000, $report['closing']);
        $this->actingAs($lender)->getJson('/api/state')->assertJsonCount(1, 'loans')->assertJsonPath('loans.0.id', $family->id);
        $this->postJson($url, $draw)->assertNotFound();
        $this->patchJson("$url/$id", $draw)->assertNotFound();
    }

    public function test_activation_for_existing_parts_respects_authority_the_depot_limit_and_prior_debt(): void
    {
        $this->travelTo('2026-05-02');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'automatic' => false]);
        $url = "/api/loans/$loan->id";
        $lender = User::factory()->create(['role' => 'lender']);
        $loan->participants()->where('role', 'lender')->update(['user_id' => $lender->id]);
        $terms = ['total' => 12000000, 'depot_mode' => 'drawn', 'depot_rate' => 0];
        $this->actingAs($lender)->patchJson("$url/depot", $terms)->assertForbidden();
        $this->actingAs($user)->patchJson("$url/depot", $terms)->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.payment_status', 'none');
        $id = $this->actingAs($lender)->postJson("$url/entries", ['kind' => 'draw', 'date' => '2026-04-16', 'amount' => 1200000])->assertOk()->json('id');
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.interest', 1500);
        $this->actingAs($user)->patchJson("$url/depot", [...$terms, 'total' => 1000000])->assertUnprocessable();
        $this->postJson("$url/entries", ['kind' => 'extra', 'date' => '2026-04-20', 'amount' => 500000])->assertOk();
        $this->deleteJson("$url/entries/$id")->assertUnprocessable();
        $this->patchJson("$url/entries/$id", ['kind' => 'draw', 'date' => '2026-04-21', 'amount' => 1200000])->assertUnprocessable();
        $this->getJson('/api/state')->assertJsonPath('loans.0.balance', 700000)
            ->assertJsonPath('loans.0.depot_used', 1200000);
    }

    public function test_a_partial_first_month_and_leap_day_use_calendar_days(): void
    {
        $this->travelTo('2028-03-01');
        $user = User::factory()->create();
        $loan = Loan::factory()->create(['owner_id' => $user->id, 'initial_draw' => 5800000, 'start' => '2028-02-16', 'automatic' => false]);
        $this->actingAs($user)->postJson("/api/loans/$loan->id/entries", ['kind' => 'draw', 'date' => '2028-02-29', 'amount' => 1160000])->assertOk();
        $this->getJson('/api/state')->assertJsonPath('loans.0.schedule.0.interest', 7100);
    }
}
