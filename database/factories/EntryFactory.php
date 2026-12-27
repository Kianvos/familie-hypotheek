<?php

namespace Database\Factories;

use App\Models\Entry;
use App\Models\Loan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Entry> */
class EntryFactory extends Factory
{
    public function definition(): array
    {
        return ['loan_id' => Loan::factory(), 'kind' => 'extra', 'date' => today()->toDateString(), 'amount' => 10000];
    }
}
