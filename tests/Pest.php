<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run on the Laravel application test case against the real
| Postgres test database, refreshed per test.
|
*/

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * A valid raw reading as a device submits it (MQTT payload or one HTTP
 * batch item).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function readingPayload(string $deviceId, array $overrides = []): array
{
    return [
        'device_id' => $deviceId,
        'reading_id' => fake()->uuid(),
        'recorded_at' => now()->subMinute()->toIso8601ZuluString('millisecond'),
        'temperature' => 4.5,
        'lat' => 30.044420,
        'lng' => 31.235712,
        'battery' => 87,
        ...$overrides,
    ];
}
