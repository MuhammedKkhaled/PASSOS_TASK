<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run on the Laravel application test case against the real
| Postgres test database, refreshed per test (each test runs in a
| transaction that is rolled back).
|
| Concurrency tests start real child processes, which cannot see an open
| transaction, so they commit their data and truncate the tables before
| each test instead.
|
| Both empty the Redis device-state database before each test.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => resetDeviceStateRedis())
    ->in('Feature');

pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->beforeEach(fn () => resetDeviceStateRedis())
    ->in('Concurrency');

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

/**
 * Empty the Redis device-state database, refusing to touch anything but
 * the dedicated test database (phpunit.xml sets it to 15).
 */
function resetDeviceStateRedis(): void
{
    if (! app()->environment('testing') || (string) config('database.redis.device_state.database') !== '15') {
        throw new RuntimeException('Device state tests must run on Redis database 15.');
    }

    Redis::connection('device_state')->flushdb();
}
