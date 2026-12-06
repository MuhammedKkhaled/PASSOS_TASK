<?php

use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Enums\ReadingSource;
use App\Enums\TokenAbility;
use App\Models\Alert;
use App\Models\Company;
use App\Models\Device;
use App\Models\Reading;
use App\Repositories\Contracts\DeviceStateRepositoryInterface;
use App\Support\Data\ReadingData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Concurrency;
use Tests\Concurrency\ChildTasks;

/*
| Every test starts PROCESSES real PHP processes with Concurrency::run().
| They share the test database and Redis and start their work at the same
| moment (see ChildTasks), so it overlaps for real.
*/

const PROCESSES = 8;

beforeEach(function (): void {
    $this->company = Company::factory()->create(['alert_threshold' => '8.00']);
    $this->device = Device::factory()->for($this->company, 'tenant')->create();
});

/**
 * A start time far enough ahead for every child to boot first.
 */
function startLine(): float
{
    return microtime(true) + 3.0;
}

/**
 * Consecutive above-threshold readings, one minute apart, ending a minute ago.
 *
 * @return list<array<string, mixed>>
 */
function aboveThresholdReadings(string $deviceId, int $count): array
{
    $first = CarbonImmutable::now()->subMinutes($count + 1);

    return array_map(fn (int $minute): array => readingPayload($deviceId, [
        'recorded_at' => $first->addMinutes($minute)->toIso8601ZuluString('millisecond'),
        'temperature' => 9.5,
    ]), range(0, $count - 1));
}

it('stores a reading sent by many processes at once exactly once', function (): void {
    $payload = readingPayload($this->device->id);
    $task = ChildTasks::ingest($this->device->id, [$payload], ReadingSource::Http, startLine());

    $statuses = array_merge(...Concurrency::run(array_fill(0, PROCESSES, $task)));

    expect(Reading::count())->toBe(1)
        ->and(array_count_values($statuses))->toEqual(['accepted' => 1, 'duplicate' => PROCESSES - 1]);
});

it('raises one alert when MQTT jobs and HTTP batches deliver the same episode at once', function (): void {
    $readings = aboveThresholdReadings($this->device->id, 3);
    $token = $this->device->createToken('test', TokenAbility::forDevice())->plainTextToken;
    $startAt = startLine();

    $results = Concurrency::run([
        ...array_fill(0, PROCESSES / 2, ChildTasks::postBatch($token, $readings, $startAt)),
        ...array_fill(0, PROCESSES / 2, ChildTasks::processMqttMessages($this->device->id, $readings, $startAt)),
    ]);

    $httpResults = array_values(array_filter($results));
    expect($httpResults)->toHaveCount(PROCESSES / 2)
        ->and(array_column($httpResults, 'status'))->each->toBe(200)
        ->and(array_sum(array_column($httpResults, 'accepted')))->toBeLessThanOrEqual(3)
        ->and(Reading::count())->toBe(3);

    $alert = Alert::sole();
    expect($alert->type)->toBe(AlertType::TemperatureHigh)
        ->and($alert->status)->toBe(AlertStatus::Delivered)
        ->and($alert->delivery_attempts)->toBe(1);
});

it('raises one alert when the readings of one episode arrive in parallel', function (): void {
    $readings = aboveThresholdReadings($this->device->id, PROCESSES);
    $startAt = startLine();

    Concurrency::run(array_map(
        fn (array $reading): Closure => ChildTasks::ingest($this->device->id, [$reading], ReadingSource::Mqtt, $startAt),
        $readings,
    ));

    $alert = Alert::sole();
    expect(Reading::count())->toBe(PROCESSES)
        ->and($alert->episode_started_at->equalTo(CarbonImmutable::parse($readings[0]['recorded_at'])))->toBeTrue()
        ->and($alert->episode_ended_at->equalTo(CarbonImmutable::parse(end($readings)['recorded_at'])))->toBeTrue()
        ->and($alert->status)->toBe(AlertStatus::Delivered);
});

it('raises one silent alert when detection runs overlap', function (): void {
    $lastSeen = CarbonImmutable::now()->subMinutes(20);
    app(DeviceStateRepositoryInterface::class)->recordReading(
        new ReadingData($this->device->id, fake()->uuid(), $lastSeen, 4.0, null, null, null),
        $lastSeen,
    );

    $exitCodes = Concurrency::run(array_fill(0, PROCESSES, ChildTasks::artisan('devices:detect-silent', startLine())));

    $alert = Alert::sole();
    expect($exitCodes)->each->toBe(0)
        ->and($alert->type)->toBe(AlertType::DeviceSilent)
        ->and($alert->status)->toBe(AlertStatus::Delivered);
});

it('runs evaluations of one device one at a time', function (): void {
    $startAt = startLine();

    [, $evaluationSeconds] = Concurrency::run([
        ChildTasks::holdEvaluationLock($this->device->id, 2.0, $startAt),
        ChildTasks::timedEvaluation($this->device->id, [], $startAt + 0.5),
    ]);

    expect($evaluationSeconds)->toBeGreaterThan(1.0);
});

it('never blocks ingestion while an evaluation holds the device lock', function (): void {
    $startAt = startLine();
    $reading = readingPayload($this->device->id);

    [, $insertSeconds] = Concurrency::run([
        ChildTasks::holdEvaluationLock($this->device->id, 2.0, $startAt),
        ChildTasks::timedInsert($this->device->id, [$reading], $startAt + 0.5),
    ]);

    expect($insertSeconds)->toBeLessThan(1.0)
        ->and(Reading::query()->where('reading_id', $reading['reading_id'])->exists())->toBeTrue();
});
