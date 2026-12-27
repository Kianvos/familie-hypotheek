<?php

namespace Database\Factories;

use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Loan> */
class LoanFactory extends Factory
{
    public function definition(): array
    {
        return ['owner_id' => User::factory(), 'kind' => 'family', 'name' => 'Woning', 'purpose' => 'Aankoop',
            'principal' => 12000000, 'initial_draw' => 12000000, 'rate' => 300, 'months' => 120, 'method' => 'linear',
            'start' => '2026-04-01', 'day' => 1, 'arrears' => true, 'automatic' => true, 'auto_from' => '2026-04-01', 'gift_mode' => 'interest'];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Loan $loan) {
            $loan->participants()->create(['name' => 'Iris', 'role' => 'borrower', 'user_id' => $loan->owner_id]);
            $loan->participants()->create(['name' => 'Paul', 'role' => 'lender']);
        });
    }
}
