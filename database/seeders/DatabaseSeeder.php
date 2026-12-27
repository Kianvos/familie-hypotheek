<?php

namespace Database\Seeders;

use App\Services\DemoAccount;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(DemoAccount $demo): void
    {
        if (app()->isLocal()) {
            $demo->create();
        }
    }
}
