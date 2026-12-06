<?php

use App\Enums\IngestStatus;
use App\Enums\ReadingSource;
use App\Jobs\EvaluateDeviceAlertsJob;
use App\Models\Company;
use App\Models\Device;
use App\Models\Reading;
use App\Repositories\Contracts\DeviceStateRepositoryInterface;
use App\Services\ReadingIngestionService;
use App\Support\Data\IngestItemResult;
use App\Support\Data\IngestResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();

    $this->company = Company::factory()->create();
    $this->device = Device::factory()->for($this->company, 'tenant')->create();
    $this->service = app(ReadingIngestionService::class);
});

/**
 * @return list<string>
 */
function statuses(IngestResult $result): array
{
    return array_map(fn (IngestItemResult $item): string => $item->status->value, $result->items);
}

it('stores an accepted reading for the device and its tenant', function (): void {
    $receivedAt = CarbonImmutable::parse('2026-12-05T10:00:00.5Z');
    $this->travelTo($receivedAt);
    $payload = readingPayload($this->device->id, [
        'recorded_at' => '2026-12-05T11:59:30.125+02:00',
        'temperature' => 6.75,
    ]);

    $result = $this->service->ingest($this->device, [$payload], ReadingSource::Mqtt, $receivedAt);

    expect(statuses($result))->toBe(['accepted']);

    $reading = Reading::sole();
    expect($reading->reading_id)->toBe($payload['reading_id'])
        ->and($reading->device_id)->toBe($this->device->id)
        ->and($reading->tenant_id)->toBe($this->company->id)
        ->and($reading->source)->toBe(ReadingSource::Mqtt)
        ->and($reading->temperature)->toBe('6.75')
        ->and($reading->battery)->toBe(87)
        ->and($reading->recorded_at->utc()->format('Y-m-d\TH:i:s.uP'))->toBe('2026-12-05T09:59:30.125000+00:00')
        ->and($reading->received_at->utc()->format('Y-m-d\TH:i:s.uP'))->toBe('2026-12-05T10:00:00.500000+00:00');
});

it('stores a reading once when it is ingested twice', function (): void {
    $payload = readingPayload($this->device->id);

    $first = $this->service->ingest($this->device, [$payload], ReadingSource::Mqtt);
    $second = $this->service->ingest($this->device, [$payload], ReadingSource::Http);

    expect(statuses($first))->toBe(['accepted'])
        ->and(statuses($second))->toBe(['duplicate'])
        ->and(Reading::count())->toBe(1)
        ->and(Reading::sole()->source)->toBe(ReadingSource::Mqtt);

    Queue::assertPushed(EvaluateDeviceAlertsJob::class, 1);
});

it('marks the second copy inside one batch as a duplicate', function (): void {
    $payload = readingPayload($this->device->id);

    $result = $this->service->ingest($this->device, [$payload, $payload], ReadingSource::Http);

    expect(statuses($result))->toBe(['accepted', 'duplicate'])
        ->and(Reading::count())->toBe(1);
});

it('treats reading_ids that differ only in case as the same reading', function (): void {
    $payload = readingPayload($this->device->id);
    $shouted = [...$payload, 'reading_id' => strtoupper($payload['reading_id'])];

    $inBatch = $this->service->ingest($this->device, [$payload, $shouted], ReadingSource::Http);
    $later = $this->service->ingest($this->device, [$shouted], ReadingSource::Http);

    expect(statuses($inBatch))->toBe(['accepted', 'duplicate'])
        ->and(statuses($later))->toBe(['duplicate'])
        ->and(Reading::count())->toBe(1);
});

it('treats a reading_id stored by another tenant as a duplicate', function (): void {
    $foreign = Reading::factory()->create();

    $result = $this->service->ingest(
        $this->device,
        [readingPayload($this->device->id, ['reading_id' => $foreign->reading_id])],
        ReadingSource::Http,
    );

    expect(statuses($result))->toBe(['duplicate'])
        ->and(Reading::sole()->device_id)->toBe($foreign->device_id);
});

it('reports every reading of a mixed batch in submission order', function (): void {
    $existing = readingPayload($this->device->id);
    $this->service->ingest($this->device, [$existing], ReadingSource::Http);
    $fresh = readingPayload($this->device->id);
    $invalid = readingPayload($this->device->id, ['temperature' => 120]);

    $result = $this->service->ingest($this->device, [$fresh, $invalid, $existing, $fresh], ReadingSource::Http);

    expect($result->items)->sequence(
        fn ($item) => $item->toEqual(IngestItemResult::accepted(0, $fresh['reading_id'])),
        fn ($item) => $item->index->toBe(1)
            ->readingId->toBe($invalid['reading_id'])
            ->status->toBe(IngestStatus::Invalid)
            ->errors->toHaveKey('temperature'),
        fn ($item) => $item->toEqual(IngestItemResult::duplicate(2, $existing['reading_id'])),
        fn ($item) => $item->toEqual(IngestItemResult::duplicate(3, $fresh['reading_id'])),
    )->and($result->summary())->toBe(['accepted' => 1, 'duplicate' => 2, 'invalid' => 1])
        ->and($result->acceptedReadingIds())->toBe([$fresh['reading_id']])
        ->and(Reading::count())->toBe(2);
});

it('accepts a valid copy that follows an invalid one with the same reading_id', function (): void {
    $valid = readingPayload($this->device->id);
    $invalid = [...$valid, 'temperature' => 'n/a'];

    $result = $this->service->ingest($this->device, [$invalid, $valid], ReadingSource::Http);

    expect(statuses($result))->toBe(['invalid', 'accepted'])
        ->and(Reading::count())->toBe(1);
});

it('rejects a reading that names another device', function (): void {
    $other = Device::factory()->for($this->company, 'tenant')->create();

    $result = $this->service->ingest($this->device, [readingPayload($other->id)], ReadingSource::Http);

    expect(statuses($result))->toBe(['invalid'])
        ->and($result->items[0]->errors)->toHaveKey('device_id')
        ->and(Reading::count())->toBe(0);
});

it('queues one alert evaluation with only the inserted readings', function (): void {
    $existing = readingPayload($this->device->id);
    $this->service->ingest($this->device, [$existing], ReadingSource::Http);
    Queue::fake();
    $first = readingPayload($this->device->id);
    $second = readingPayload($this->device->id);

    $this->service->ingest($this->device, [$first, $existing, $second, $first], ReadingSource::Http);

    Queue::assertPushedOn('alerts', EvaluateDeviceAlertsJob::class, function (EvaluateDeviceAlertsJob $job) use ($first, $second): bool {
        return $job->deviceId === $this->device->id
            && collect($job->readingIds)->sort()->values()->all() === collect([$first['reading_id'], $second['reading_id']])->sort()->values()->all();
    });
    Queue::assertPushed(EvaluateDeviceAlertsJob::class, 1);
});

it('queues no alert evaluation when nothing was inserted', function (): void {
    $existing = readingPayload($this->device->id);
    $this->service->ingest($this->device, [$existing], ReadingSource::Http);
    Queue::fake();

    $this->service->ingest($this->device, [$existing, readingPayload($this->device->id, ['battery' => 500])], ReadingSource::Http);

    Queue::assertNothingPushed();
});

it('inserts batches larger than one insert chunk', function (): void {
    $payloads = collect(range(1, 501))->map(fn (): array => readingPayload($this->device->id))->all();

    $result = $this->service->ingest($this->device, $payloads, ReadingSource::Http);

    expect($result->count(IngestStatus::Accepted))->toBe(501)
        ->and(Reading::count())->toBe(501);
    Queue::assertPushed(EvaluateDeviceAlertsJob::class, fn (EvaluateDeviceAlertsJob $job): bool => count($job->readingIds) === 501);
});

it('records the newest inserted reading in the live device state', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-05T12:00:00Z'));
    $newest = readingPayload($this->device->id, ['recorded_at' => '2026-12-05T11:59:00Z']);

    $this->service->ingest($this->device, [readingPayload($this->device->id, ['recorded_at' => '2026-12-05T11:58:00Z']), $newest], ReadingSource::Mqtt);

    $state = app(DeviceStateRepositoryInterface::class)->find($this->device->id);
    expect($state->lastReadingId)->toBe($newest['reading_id'])
        ->and($state->lastSeenAt->toJSON())->toBe('2026-12-05T12:00:00.000000Z');
});

it('does not touch the device state for duplicates only', function (): void {
    $payload = readingPayload($this->device->id, ['recorded_at' => '2026-12-05T09:59:00Z']);
    $this->service->ingest($this->device, [$payload], ReadingSource::Mqtt, CarbonImmutable::parse('2026-12-05T10:00:00Z'));

    $this->service->ingest($this->device, [$payload], ReadingSource::Mqtt, CarbonImmutable::parse('2026-12-05T10:30:00Z'));

    expect(app(DeviceStateRepositoryInterface::class)->find($this->device->id)->lastSeenAt->toJSON())->toBe('2026-12-05T10:00:00.000000Z');
});

it('still stores readings when the device state cannot be updated', function (): void {
    Log::spy();
    $states = Mockery::mock(DeviceStateRepositoryInterface::class);
    $states->shouldReceive('recordReading')->andThrow(new RuntimeException('Redis is down'));
    app()->instance(DeviceStateRepositoryInterface::class, $states);

    $result = app(ReadingIngestionService::class)->ingest($this->device, [readingPayload($this->device->id)], ReadingSource::Mqtt);

    expect(statuses($result))->toBe(['accepted'])
        ->and(Reading::count())->toBe(1);
    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => $message === 'Device state update failed' && $context['error'] === 'Redis is down')
        ->once();
});
