<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class PartnerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function invitation(User $user): string
    {
        return $this->actingAs($user)->postJson('/api/partner', ['action' => 'invite'])->assertOk()->json('code');
    }

    public function test_both_accounts_share_current_and_future_loans_and_access_is_removed_on_unlink(): void
    {
        [$alice,$bob,$third] = User::factory(3)->create();
        $family = Loan::factory()->create(['owner_id' => $alice->id]);
        $bank = Loan::factory()->create(['owner_id' => $bob->id, 'kind' => 'bank', 'name' => 'Bank']);
        $code = $this->invitation($alice);
        $link = ['code' => $code, 'consent' => true];

        $this->postJson('/api/partner/accept', $link)->assertUnprocessable();
        $this->actingAs($bob)->postJson('/api/partner/accept', ['code' => $code])->assertUnprocessable();
        $this->postJson('/api/invitation', ['code' => $code])->assertOk()->assertJsonPath('name', $alice->name);
        $this->postJson('/api/partner/accept', $link)->assertOk();
        $this->postJson('/api/partner', ['action' => 'invite'])->assertUnprocessable();
        $this->getJson('/api/state')->assertJsonCount(2, 'loans')->assertJsonPath('user.partner', $alice->name);
        $this->actingAs($alice->fresh())->getJson('/api/state')->assertJsonCount(2, 'loans')->assertJsonPath('loans.1.name', 'Bank');
        $this->get("/api/loans/$bank->id/documents/jaar")->assertOk();
        Loan::factory()->create(['owner_id' => $alice->id, 'kind' => 'bank']);
        $this->actingAs($bob->fresh())->getJson('/api/state')->assertJsonCount(3, 'loans');
        $this->actingAs($third)->postJson('/api/partner/accept', $link)->assertUnprocessable();
        $other = $this->invitation($third);
        $this->actingAs($bob->fresh())->postJson('/api/partner/accept', ['code' => $other, 'consent' => true])->assertUnprocessable();
        $this->postJson('/api/partner', ['action' => 'unlink'])->assertOk();
        $this->getJson('/api/state')->assertJsonCount(1, 'loans')->assertJsonPath('user.partner', null);
        $this->actingAs($bob->fresh())->getJson("/api/loans/$family->id/documents/jaar")->assertNotFound();
        $this->actingAs($alice->fresh())->getJson("/api/loans/$bank->id/documents/jaar")->assertNotFound();
    }

    public function test_new_invites_replace_old_ones_and_expire_in_seven_days(): void
    {
        [$one,$two] = User::factory(2)->create();
        $old = $this->invitation($one);
        $new = $this->invitation($one);
        $this->actingAs($two)->postJson('/api/partner/accept', ['code' => $old, 'consent' => true])->assertUnprocessable();
        $this->travel(8)->days();
        $this->postJson('/api/partner/accept', ['code' => $new, 'consent' => true])->assertUnprocessable();
        $canceled = $this->invitation($one);
        $this->postJson('/api/partner', ['action' => 'cancel'])->assertOk();
        $this->actingAs($two)->postJson('/api/partner/accept', ['code' => $canceled, 'consent' => true])->assertUnprocessable();
        $this->assertNull($two->fresh()->partner_id);
    }

    public function test_two_couples_share_one_family_loan_but_neither_lender_can_access_the_bank_loan(): void
    {
        [$child,$partner,$father,$mother] = User::factory(4)->create();
        $loan = Loan::factory()->create(['owner_id' => $child->id]);
        $bank = Loan::factory()->create(['owner_id' => $child->id, 'kind' => 'bank']);
        $borrowerCode = $this->invitation($child);
        $this->actingAs($partner)->postJson('/api/partner/accept', ['code' => $borrowerCode, 'consent' => true])->assertOk();
        $code = $this->actingAs($child->fresh())->postJson("/api/loans/$loan->id/access", [
            'participant' => $loan->participants->firstWhere('role', 'lender')->id, 'action' => 'invite'])->assertOk()->json('code');
        $this->actingAs($partner->fresh())->postJson('/api/join', ['code' => $code])->assertUnprocessable();
        $this->actingAs($father)->postJson('/api/join', ['code' => $code])->assertOk();
        $lenderCode = $this->invitation($father);
        $this->actingAs($mother)->postJson('/api/partner/accept', ['code' => $lenderCode, 'consent' => true])->assertOk();
        foreach ([$father, $mother] as $lender) {
            $this->actingAs($lender->fresh())->getJson('/api/state')->assertJsonCount(1, 'loans')
                ->assertJsonPath('loans.0.id', $loan->id)->assertJsonPath('loans.0.role', 'lender');
            $this->getJson("/api/loans/$bank->id/documents/schema")->assertNotFound();
        }
        $this->actingAs($partner->fresh())->getJson('/api/state')->assertJsonCount(2, 'loans');
    }
}
