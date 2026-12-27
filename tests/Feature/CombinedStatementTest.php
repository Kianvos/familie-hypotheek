<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\View\View;
use Tests\TestCase;

class CombinedStatementTest extends TestCase
{
    use LazilyRefreshDatabase;

    private array $statement = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-01-02');
        view()->composer('combined-statement', function (View $view): void {
            $this->statement = $view->getData();
        });
    }

    public function test_combines_household_bank_and_family_loans_through_december_31_by_payment_date(): void
    {
        [$borrower, $partner] = User::factory(2)->create();
        $borrower->partner_id = $partner->id;
        $borrower->save();
        $family = Loan::factory()->create(['owner_id' => $borrower->id, 'start' => '2024-06-01', 'automatic' => false, 'name' => 'Familie <A>']);
        $bank = Loan::factory()->create(['owner_id' => $partner->id, 'start' => '2025-01-01', 'automatic' => false,
            'name' => 'Bank', 'kind' => 'bank', 'depot_mode' => 'full', 'initial_draw' => 10000000]);
        Loan::factory()->create(['owner_id' => $partner->id, 'start' => '2026-01-01', 'name' => 'Latere lening']);
        Loan::factory()->create(['start' => '2025-01-01', 'name' => 'Ander huishouden']);
        $family->entries()->createMany([
            ['kind' => 'extra', 'date' => '2024-12-30', 'amount' => 500000],
            ['kind' => 'extra', 'date' => '2025-01-01', 'amount' => 50000],
            ['kind' => 'payment', 'date' => '2025-12-31', 'period' => '2025-11', 'amount' => 130000, 'interest' => 30000],
            ['kind' => 'payment', 'date' => '2026-01-01', 'period' => '2025-12', 'amount' => 130000, 'interest' => 30000],
            ['kind' => 'gift', 'date' => '2025-09-01', 'amount' => 80000, 'note' => 'Privégift'],
        ]);
        $bank->entries()->createMany([
            ['kind' => 'draw', 'date' => '2025-01-02', 'amount' => 250000],
            ['kind' => 'payment', 'date' => '2025-02-01', 'period' => '2025-01', 'amount' => 140000, 'interest' => 40000, 'depot_credit' => 10000],
            ['kind' => 'payment', 'date' => '2025-03-01', 'period' => '2025-02', 'amount' => 140000, 'interest' => 40000, 'confirmed' => false],
        ]);

        $response = $this->actingAs($borrower)->get('/api/documents/jaar?role=borrower&year=2025');

        $response->assertOk()->assertDownload('gecombineerd-jaaroverzicht-2025-leningnemer.pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertSame(['Bank', 'Familie <A>'], $this->statement['parts']->pluck('name')->all());
        $this->view('combined-statement', $this->statement)
            ->assertSee('01-01-2025 t/m 31-12-2025')->assertSee('Familie <A>')->assertDontSee('Familie <A>', false)
            ->assertSee('Voorlopig overzicht')->assertDontSee('Privégift')
            ->assertSeeInOrder(['115.000,00', '120.000,00', '2.500,00', '232.500,00', '700,00', '100,00', '600,00']);
    }

    public function test_lender_sees_only_shared_loans_and_never_the_borrowers_bank_details(): void
    {
        [$borrower, $lender] = User::factory(2)->create();
        $family = Loan::factory()->create(['owner_id' => $borrower->id, 'start' => '2025-12-01', 'name' => 'Gedeeld']);
        $family->participants()->where('role', 'lender')->update(['user_id' => $lender->id]);
        Loan::factory()->create(['owner_id' => $borrower->id, 'start' => '2025-01-01', 'kind' => 'bank', 'name' => 'Privébank']);
        Loan::factory()->create(['owner_id' => $lender->id, 'start' => '2025-01-01', 'name' => 'Zelf geleend']);

        $this->actingAs($lender)->get('/api/documents/jaar?role=lender&year=2026')
            ->assertOk()->assertDownload('gecombineerd-jaaroverzicht-2026-geldgever.pdf');
        $this->assertSame(['Gedeeld'], $this->statement['parts']->pluck('name')->all());
        $this->view('combined-statement', $this->statement)->assertSee('Totaal uitgeleend')->assertSee('02-01-2026');
        $this->get('/api/documents/jaar?role=borrower&year=2026')->assertOk();
        $this->assertSame(['Zelf geleend'], $this->statement['parts']->pluck('name')->all());
        $family->participants()->where('role', 'lender')->update(['user_id' => null]);
        $this->getJson('/api/documents/jaar?role=lender&year=2026')->assertNotFound();
    }

    public function test_requires_an_authenticated_user_valid_role_and_available_year(): void
    {
        $this->getJson('/api/documents/jaar?role=borrower&year=2025')->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/documents/jaar?role=other&year=2027')->assertUnprocessable()->assertJsonValidationErrors(['role', 'year']);
        $this->getJson('/api/documents/jaar?role=borrower&year=2025')->assertNotFound();
    }
}
