<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoAccount
{
    public function __construct(private LoanLedger $ledger) {}

    /** No reusable demo credentials or shared preview accounts. */
    public function create(): array
    {
        return DB::transaction(function () {
            $users = [];
            foreach (['borrower' => 'Lars van Dijk', 'lender' => 'Jan van Dijk'] as $role => $name) {
                $users[$role] = User::create(['role' => $role, 'name' => $name, 'email' => Str::uuid().'@example.invalid', 'password' => Str::random(50), 'demo' => true]);
            }
            $this->example($users['borrower'], $users['lender']);
            $this->example($users['borrower'], null);
            $this->example(null, $users['lender']);

            return ['borrower' => $users['borrower']->id, 'lender' => $users['lender']->id];
        });
    }

    private function example(?User $borrower, ?User $lender): void
    {
        $family = (bool) $lender;
        $depot = $borrower ? ($family ? 1500000 : 3500000) : 0;
        $amount = $family ? ($borrower ? 10000000 : 7500000) : 25000000;
        $start = today()->startOfMonth()->subMonths(66)->toDateString();
        $loan = Loan::create([
            'owner_id' => ($borrower ?? $lender)->id, 'kind' => $family ? 'family' : 'bank',
            'name' => $family ? ($borrower ? 'Familiehypotheek' : 'Hypotheek Emma') : 'Bankhypotheek',
            'reference' => $family ? 'FH-001' : 'RB-002', 'purpose' => 'Aankoop eigen woning',
            'address' => $borrower ? 'Lindelaan 18, Amersfoort' : 'Singel 14, Utrecht',
            'principal' => $amount, 'initial_draw' => $amount - $depot, 'depot_mode' => $family ? 'drawn' : 'full',
            'depot_rate' => $family ? 0 : 350, 'months' => 360, 'start' => $start,
            'day' => 1, 'arrears' => true, 'automatic' => true, 'auto_from' => $start,
            'rate' => $family ? 350 : 385, 'method' => $family ? 'linear' : 'annuity', 'gift_mode' => $family ? 'interest' : 'none',
        ]);
        $loan->participants()->createMany([
            ['name' => $borrower?->name ?? 'Emma van Dijk', 'role' => 'borrower', 'user_id' => $borrower?->id],
            ['name' => $lender?->name ?? 'Rabobank', 'role' => 'lender', 'user_id' => $lender?->id],
        ]);
        if ($borrower) {
            $loan->participants()->create(['name' => 'Sophie Bakker', 'role' => 'borrower']);
        }
        if ($family) {
            $loan->participants()->create(['name' => 'Els van Dijk', 'role' => 'lender']);
        }
        if ($depot) {
            $loan->entries()->createMany([
                ['kind' => 'draw', 'date' => today()->startOfMonth()->subMonths(3)->day(16)->toDateString(),
                    'amount' => $family ? 350000 : 1150000, 'note' => $family ? 'Isolatie · factuur 108' : 'Aanbouw · eerste termijn'],
                ['kind' => 'draw', 'date' => today()->startOfMonth()->subMonth()->day(9)->toDateString(),
                    'amount' => $family ? 235000 : 560000, 'note' => $family ? 'Vloerverwarming' : 'Kozijnen · factuur 264'],
            ]);
        }
        $this->ledger->sync($loan);
        $loan->entries()->update(['confirmed' => true]);
        if ($family) {
            foreach ($loan->entries->where('kind', 'payment')->sortBy('date')->chunk(3) as $group) {
                if ($group->last()->date >= today()->startOfMonth()->subMonths(2)->toDateString()) {
                    continue;
                }
                $loan->entries()->create(['kind' => 'gift', 'date' => $group->last()->date, 'amount' => $group->sum('interest')]);
            }
            $loan->entries()->create(['kind' => 'gift', 'date' => today()->subDays(3)->toDateString(), 'amount' => 25000, 'note' => 'Schenking van Jan en Els']);
            $loan->entries()->create(['kind' => 'extra', 'date' => today()->subDays(8)->toDateString(), 'amount' => 500000, 'note' => 'Extra afgelost uit spaargeld']);
        }
    }
}
