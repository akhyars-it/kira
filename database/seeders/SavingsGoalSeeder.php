<?php

namespace Database\Seeders;

use App\Models\SavingsGoal;
use Illuminate\Database\Seeder;

class SavingsGoalSeeder extends Seeder
{
    /**
     * Sample data for local development: php artisan db:seed --class=SavingsGoalSeeder
     */
    public function run(): void
    {
        SavingsGoal::factory()->count(3)->create();
    }
}
