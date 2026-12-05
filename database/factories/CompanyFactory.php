<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'alert_threshold' => '8.00',
        ];
    }

    public function threshold(string $threshold): static
    {
        return $this->state(fn (array $attributes) => [
            'alert_threshold' => $threshold,
        ]);
    }
}
