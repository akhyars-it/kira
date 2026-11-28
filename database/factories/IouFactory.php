<?php

namespace Database\Factories;

use App\Models\Iou;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Iou>
 */
class IouFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'direction' => fake()->randomElement(Iou::DIRECTIONS),
            'person_name' => fake()->name(),
            'amount_sen' => fake()->numberBetween(100, 50000),
            'occurred_on' => now()->toDateString(),
            'is_settled' => false,
        ];
    }

    public function settled(): static
    {
        return $this->state(fn () => ['is_settled' => true, 'settled_on' => now()->toDateString()]);
    }
}
