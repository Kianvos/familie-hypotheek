<?php

namespace Database\Factories;

use App\Models\Loan;
use App\Models\Participant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Participant> */
class ParticipantFactory extends Factory
{
    public function definition(): array
    {
        return ['loan_id' => Loan::factory(), 'role' => 'borrower', 'name' => fake()->name()];
    }
}
