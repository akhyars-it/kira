<?php

namespace Database\Factories;

use App\Models\SavingsGoal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavingsGoal>
 */
class SavingsGoalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->words(2, true),
            'icon' => fake()->randomElement(SavingsGoal::ICONS),
            'target_sen' => 100000,
            'saved_sen' => 0,
            'status' => 'active',
        ];
    }
}
