<?php

namespace Database\Factories;

use App\Enums\ReadingSource;
use App\Models\Device;
use App\Models\Reading;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reading>
 */
class ReadingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'device_id' => Device::factory(),
            'tenant_id' => fn (array $attributes): string => Device::query()->withoutGlobalScopes()->findOrFail($attributes['device_id'])->tenant_id,
            'reading_id' => fake()->uuid(),
            'recorded_at' => now()->subSeconds(fake()->numberBetween(0, 3600)),
            'received_at' => now(),
            'temperature' => fake()->randomFloat(2, 2, 8),
            'lat' => fake()->latitude(),
            'lng' => fake()->longitude(),
            'battery' => fake()->numberBetween(0, 100),
            'source' => ReadingSource::Http,
        ];
    }
}
