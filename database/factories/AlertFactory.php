<?php

namespace Database\Factories;

use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Models\Alert;
use App\Models\Device;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Alert>
 */
class AlertFactory extends Factory
{
    /**
     * Define the model's default state: a pending temperature alert.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $triggeredAt = now()->subMinutes(fake()->numberBetween(1, 600));
        $triggerReadingId = fake()->uuid();

        return [
            'device_id' => Device::factory(),
            'tenant_id' => fn (array $attributes): string => Device::query()->withoutGlobalScopes()->findOrFail($attributes['device_id'])->tenant_id,
            'type' => AlertType::TemperatureHigh,
            'status' => AlertStatus::Pending,
            'threshold' => '8.00',
            'trigger_reading_id' => $triggerReadingId,
            'dedupe_key' => $triggerReadingId,
            'episode_started_at' => $triggeredAt->copy()->subMinutes(2),
            'episode_ended_at' => $triggeredAt,
            'triggered_at' => $triggeredAt,
            'peak_temperature' => fake()->randomFloat(2, 8.5, 15),
            'delivery_attempts' => 0,
        ];
    }

    public function delivered(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AlertStatus::Delivered,
            'delivery_attempts' => 1,
            'delivered_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AlertStatus::Failed,
            'delivery_attempts' => 3,
            'last_error' => 'Notifier unavailable.',
            'failed_at' => now(),
        ]);
    }

    public function silent(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => AlertType::DeviceSilent,
            'threshold' => null,
            'trigger_reading_id' => null,
            'dedupe_key' => (string) $attributes['triggered_at']->getTimestamp(),
            'episode_started_at' => null,
            'episode_ended_at' => null,
            'peak_temperature' => null,
        ]);
    }
}
