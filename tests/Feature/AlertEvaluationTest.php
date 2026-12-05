<?php

use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Enums\ReadingSource;
use App\Jobs\DeliverAlertJob;
use App\Models\Alert;
use App\Models\Company;
use App\Models\Device;
use App\Services\AlertEvaluationService;
use App\Services\ReadingIngestionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

/**
 * Readings in these tests are one minute apart on the recorded_at timeline,
 * starting at BASE_TIME; the company threshold is 8.00.
 */
const BASE_TIME = '2026-12-05T08:00:00Z';

beforeEach(function (): void {
    Queue::fake([DeliverAlertJob::class]);
    $this->travelTo(CarbonImmutable::parse('2026-12-05T12:00:00Z'));

    $this->company = Company::factory()->create(['alert_threshold' => '8.00']);
    $this->device = Device::factory()->for($this->company, 'tenant')->create();
});

function minuteAt(int|float $minute): CarbonImmutable
{
    return CarbonImmutable::parse(BASE_TIME)->addSeconds((int) round($minute * 60));
}

/**
 * Ingest one batch (evaluation runs synchronously after it).
 *
 * @param  array<int|string, float>  $temperatures  temperature by minute offset
 * @return array<int|string, string> reading_id by minute offset
 */
function ingestAt(Device $device, array $temperatures): array
{
    $payloads = [];

    foreach ($temperatures as $minute => $temperature) {
        $payloads[$minute] = readingPayload($device->id, [
            'recorded_at' => minuteAt((float) $minute)->toIso8601ZuluString('millisecond'),
            'temperature' => $temperature,
        ]);
    }

    app(ReadingIngestionService::class)->ingest($device, array_values($payloads), ReadingSource::Http);

    return array_map(fn (array $payload): string => $payload['reading_id'], $payloads);
}

/**
 * Ingest each reading as its own batch, in the given order.
 *
 * @param  array<int|string, float>  $temperatures
 * @return array<int|string, string>
 */
function ingestOneByOne(Device $device, array $temperatures): array
{
    $ids = [];

    foreach ($temperatures as $minute => $temperature) {
        $ids += ingestAt($device, [$minute => $temperature]);
    }

    return $ids;
}

it('raises one alert at the third consecutive reading above the threshold', function (): void {
    $ids = ingestAt($this->device, [0 => 8.5, 1 => 9.75, 2 => 9.1]);

    $alert = Alert::sole();
    expect($alert->type)->toBe(AlertType::TemperatureHigh)
        ->and($alert->status)->toBe(AlertStatus::Pending)
        ->and($alert->device_id)->toBe($this->device->id)
        ->and($alert->tenant_id)->toBe($this->company->id)
        ->and($alert->threshold)->toBe('8.00')
        ->and($alert->trigger_reading_id)->toBe($ids[2])
        ->and($alert->dedupe_key)->toBe($ids[2])
        ->and($alert->triggered_at->equalTo(minuteAt(2)))->toBeTrue()
        ->and($alert->episode_started_at->equalTo(minuteAt(0)))->toBeTrue()
        ->and($alert->episode_ended_at->equalTo(minuteAt(2)))->toBeTrue()
        ->and($alert->peak_temperature)->toBe('9.75');

    Queue::assertPushedOn('notifications', DeliverAlertJob::class, fn (DeliverAlertJob $job): bool => $job->alertId === $alert->id);
});

it('does not alert for fewer than three readings above the threshold', function (): void {
    ingestAt($this->device, [0 => 9, 1 => 9, 2 => 7, 3 => 9, 4 => 9]);

    expect(Alert::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('treats a reading equal to the threshold as not above it', function (): void {
    ingestAt($this->device, [0 => 9, 1 => 8.00, 2 => 9, 3 => 9]);

    expect(Alert::count())->toBe(0);
});

it('alerts on out-of-order readings at the third reading by recorded_at', function (): void {
    $ids = ingestOneByOne($this->device, [2 => 9, 0 => 9, 1 => 9]);

    $alert = Alert::sole();
    expect($alert->trigger_reading_id)->toBe($ids[2])
        ->and($alert->triggered_at->equalTo(minuteAt(2)))->toBeTrue()
        ->and($alert->episode_started_at->equalTo(minuteAt(0)))->toBeTrue();
});

it('does not alert when a late reading below the threshold breaks the run', function (): void {
    ingestOneByOne($this->device, [0 => 9, 2 => 9, 1 => 6]);

    expect(Alert::count())->toBe(0);
});

it('raises a single alert for a long episode and extends it', function (string $ingest): void {
    $ingest($this->device, [0 => 9, 1 => 9, 2 => 9, 3 => 11.5, 4 => 9, 5 => 9]);

    $alert = Alert::sole();
    expect($alert->triggered_at->equalTo(minuteAt(2)))->toBeTrue()
        ->and($alert->episode_started_at->equalTo(minuteAt(0)))->toBeTrue()
        ->and($alert->episode_ended_at->equalTo(minuteAt(5)))->toBeTrue()
        ->and($alert->peak_temperature)->toBe('11.50');
    Queue::assertPushed(DeliverAlertJob::class, 1);
})->with(['in one batch' => 'ingestAt', 'one by one' => 'ingestOneByOne']);

it('applies the cooldown to a new episode and alerts again after it', function (): void {
    ingestAt($this->device, [0 => 9, 1 => 9, 2 => 9, 3 => 9, 4 => 9, 5 => 9, 6 => 5]);
    ingestAt($this->device, [7 => 9, 8 => 9, 9 => 9, 10 => 5]);

    expect(Alert::count())->toBe(1);

    $ids = ingestAt($this->device, [20 => 9, 21 => 9, 22 => 9]);

    expect(Alert::count())->toBe(2)
        ->and(Alert::query()->latest('id')->first()->trigger_reading_id)->toBe($ids[22]);
});

it('allows a new alert exactly ten minutes after the previous one', function (): void {
    ingestAt($this->device, [0 => 9, 1 => 9, 2 => 9, 3 => 5]);
    ingestAt($this->device, [10 => 9, 11 => 9, 12 => 9]);

    expect(Alert::count())->toBe(2);
});

it('moves the alert of an episode that outlasts the cooldown to the first reading after it', function (): void {
    ingestAt($this->device, [0 => 9, 1 => 9, 2 => 9, 3 => 5]);
    $ids = ingestAt($this->device, [4 => 9, 5 => 9, 6 => 9, 7 => 9, 8 => 9, 9 => 9, 10 => 9, 11 => 9, 12 => 9, 13 => 9]);

    $second = Alert::query()->latest('id')->first();
    expect(Alert::count())->toBe(2)
        ->and($second->trigger_reading_id)->toBe($ids[12])
        ->and($second->triggered_at->equalTo(minuteAt(12)))->toBeTrue()
        ->and($second->episode_started_at->equalTo(minuteAt(4)))->toBeTrue()
        ->and($second->episode_ended_at->equalTo(minuteAt(13)))->toBeTrue();
});

it('applies the cooldown to a backfilled episode just before an existing alert', function (): void {
    ingestAt($this->device, [20 => 9, 21 => 9, 22 => 9]);
    ingestAt($this->device, [14 => 9, 15 => 9, 16 => 9, 17 => 5]);

    expect(Alert::count())->toBe(1);
});

it('never raises a second alert for duplicate readings', function (): void {
    $payloads = collect([0, 1, 2])->map(fn (int $minute): array => readingPayload($this->device->id, [
        'recorded_at' => minuteAt($minute)->toIso8601ZuluString(),
        'temperature' => 9,
    ]))->all();

    app(ReadingIngestionService::class)->ingest($this->device, $payloads, ReadingSource::Http);
    app(ReadingIngestionService::class)->ingest($this->device, $payloads, ReadingSource::Mqtt);
    app(AlertEvaluationService::class)->evaluate($this->device->id, array_column($payloads, 'reading_id'));

    expect(Alert::count())->toBe(1);
    Queue::assertPushed(DeliverAlertJob::class, 1);
});

it('uses each company threshold', function (): void {
    $strictCompany = Company::factory()->create(['alert_threshold' => '5.00']);
    $strictDevice = Device::factory()->for($strictCompany, 'tenant')->create();

    ingestAt($this->device, [0 => 6, 1 => 6, 2 => 6]);
    ingestAt($strictDevice, [0 => 6, 1 => 6, 2 => 6]);

    expect(Alert::query()->pluck('device_id')->all())->toBe([$strictDevice->id])
        ->and(Alert::sole()->threshold)->toBe('5.00');
});

it('evaluates each device on its own readings', function (): void {
    $otherDevice = Device::factory()->for($this->company, 'tenant')->create();

    ingestAt($this->device, [0 => 9, 1 => 9]);
    ingestAt($otherDevice, [2 => 9]);

    expect(Alert::count())->toBe(0);
});

it('orders readings with the same recorded_at by reading_id', function (): void {
    $payloads = collect(['00000000-0000-4000-8000-000000000003', '00000000-0000-4000-8000-000000000001', '00000000-0000-4000-8000-000000000002'])
        ->map(fn (string $readingId): array => readingPayload($this->device->id, [
            'reading_id' => $readingId,
            'recorded_at' => minuteAt(0)->toIso8601ZuluString(),
            'temperature' => 9,
        ]))->all();

    app(ReadingIngestionService::class)->ingest($this->device, $payloads, ReadingSource::Http);

    expect(Alert::sole()->trigger_reading_id)->toBe('00000000-0000-4000-8000-000000000003');
});
