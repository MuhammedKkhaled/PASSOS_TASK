<?php

use App\Repositories\Contracts\DeviceStateRepositoryInterface;
use App\Support\Data\ReadingData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Redis;

beforeEach(function (): void {
    $this->states = app(DeviceStateRepositoryInterface::class);
    $this->deviceId = fake()->uuid();
    $this->redis = Redis::connection('device_state');
});

function stateReading(string $deviceId, string $recordedAt, float $temperature = 4.5, ?string $readingId = null): ReadingData
{
    return new ReadingData(
        deviceId: $deviceId,
        readingId: $readingId ?? fake()->uuid(),
        recordedAt: CarbonImmutable::parse($recordedAt),
        temperature: $temperature,
        lat: 30.04442,
        lng: null,
        battery: 80,
    );
}

it('records the last reading, last-seen time and last-seen index', function (): void {
    $reading = stateReading($this->deviceId, '2026-12-05T09:59:00.25Z', 6.5);

    $this->states->recordReading($reading, CarbonImmutable::parse('2026-12-05T10:00:00.5Z'));

    $state = $this->states->find($this->deviceId);
    expect($state->lastSeenAt->toJSON())->toBe('2026-12-05T10:00:00.500000Z')
        ->and($state->lastReadingId)->toBe($reading->readingId)
        ->and($state->lastRecordedAt->toJSON())->toBe('2026-12-05T09:59:00.250000Z')
        ->and($state->temperature)->toBe('6.50')
        ->and($state->lat)->toBe('30.044420')
        ->and($state->lng)->toBeNull()
        ->and($state->battery)->toBe(80)
        ->and($this->states->seenBefore(CarbonImmutable::parse('2026-12-05T11:00:00Z'), 10))
        ->toBe([$this->deviceId => 1796464800500000]);
});

it('keeps the newest reading when an older one arrives later', function (): void {
    $newer = stateReading($this->deviceId, '2026-12-05T09:59:00Z', 5);
    $this->states->recordReading($newer, CarbonImmutable::parse('2026-12-05T10:00:00Z'));

    $this->states->recordReading(stateReading($this->deviceId, '2026-12-05T09:00:00Z', 9), CarbonImmutable::parse('2026-12-05T10:05:00Z'));

    $state = $this->states->find($this->deviceId);
    expect($state->lastReadingId)->toBe($newer->readingId)
        ->and($state->temperature)->toBe('5.00')
        ->and($state->lastSeenAt->toJSON())->toBe('2026-12-05T10:05:00.000000Z');
});

it('never moves last-seen backwards', function (): void {
    $this->states->recordReading(stateReading($this->deviceId, '2026-12-05T09:00:00Z'), CarbonImmutable::parse('2026-12-05T10:05:00Z'));
    $later = stateReading($this->deviceId, '2026-12-05T09:30:00Z');

    $this->states->recordReading($later, CarbonImmutable::parse('2026-12-05T10:00:00Z'));

    $state = $this->states->find($this->deviceId);
    expect($state->lastSeenAt->toJSON())->toBe('2026-12-05T10:05:00.000000Z')
        ->and($state->lastReadingId)->toBe($later->readingId);
});

it('breaks a recorded_at tie by reading_id', function (): void {
    $receivedAt = CarbonImmutable::parse('2026-12-05T10:00:00Z');
    $this->states->recordReading(stateReading($this->deviceId, '2026-12-05T09:00:00Z', 5, 'bbbbbbbb-0000-4000-8000-000000000000'), $receivedAt);
    $this->states->recordReading(stateReading($this->deviceId, '2026-12-05T09:00:00Z', 6, 'aaaaaaaa-0000-4000-8000-000000000000'), $receivedAt);

    expect($this->states->find($this->deviceId)->lastReadingId)->toBe('bbbbbbbb-0000-4000-8000-000000000000');
});

it('lets one caller claim a silence, until the device is seen again', function (): void {
    $this->states->recordReading(stateReading($this->deviceId, '2026-12-05T09:00:00Z'), CarbonImmutable::parse('2026-12-05T09:00:00Z'));
    $lastSeen = $this->states->seenBefore(CarbonImmutable::parse('2026-12-05T10:00:00Z'), 10)[$this->deviceId];

    expect($this->states->claimSilence($this->deviceId, $lastSeen))->toBeTrue()
        ->and($this->states->claimSilence($this->deviceId, $lastSeen))->toBeFalse();

    $this->states->recordReading(stateReading($this->deviceId, '2026-12-05T09:30:00Z'), CarbonImmutable::parse('2026-12-05T09:30:00Z'));

    expect($this->redis->exists("device:{$this->deviceId}:silent"))->toBe(0);
});

it('refuses a claim when the device was seen since it was found silent', function (): void {
    $this->states->recordReading(stateReading($this->deviceId, '2026-12-05T09:00:00Z'), CarbonImmutable::parse('2026-12-05T09:00:00Z'));
    $staleLastSeen = $this->states->seenBefore(CarbonImmutable::parse('2026-12-05T10:00:00Z'), 10)[$this->deviceId];
    $this->states->recordReading(stateReading($this->deviceId, '2026-12-05T09:59:00Z'), CarbonImmutable::parse('2026-12-05T09:59:00Z'));

    expect($this->states->claimSilence($this->deviceId, $staleLastSeen))->toBeFalse();
});

it('forgets every key of a device', function (): void {
    $this->states->recordReading(stateReading($this->deviceId, '2026-12-05T09:00:00Z'), CarbonImmutable::parse('2026-12-05T09:00:00Z'));

    $this->states->forget($this->deviceId);

    expect($this->states->find($this->deviceId))->toBeNull()
        ->and($this->states->seenBefore(CarbonImmutable::parse('2026-12-06T00:00:00Z'), 10))->toBe([]);
});
