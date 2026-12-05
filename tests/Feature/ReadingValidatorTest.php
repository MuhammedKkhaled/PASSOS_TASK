<?php

use App\Services\ReadingValidator;
use App\Support\Data\ReadingData;
use Carbon\CarbonImmutable;
use Illuminate\Support\MessageBag;

beforeEach(function (): void {
    $this->validator = new ReadingValidator;
    $this->now = CarbonImmutable::parse('2026-12-05T12:00:00Z');
    $this->deviceId = fake()->uuid();
    $this->travelTo($this->now);
});

it('normalizes a valid reading', function (): void {
    $reading = $this->validator->validate(readingPayload($this->deviceId, [
        'device_id' => strtoupper($this->deviceId),
        'reading_id' => 'A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11',
        'recorded_at' => '2026-12-05T13:30:15.250+02:00',
        'temperature' => '7.25',
        'battery' => 55,
    ]), $this->now);

    expect($reading)->toBeInstanceOf(ReadingData::class)
        ->and($reading->deviceId)->toBe($this->deviceId)
        ->and($reading->readingId)->toBe('a0eebc99-9c0b-4ef8-bb6d-6bb9bd380a11')
        ->and($reading->recordedAt->format('Y-m-d\TH:i:s.uP'))->toBe('2026-12-05T11:30:15.250000+00:00')
        ->and($reading->temperature)->toBe(7.25)
        ->and($reading->battery)->toBe(55);
});

it('treats location and battery as optional', function (array $overrides): void {
    $payload = array_diff_key(readingPayload($this->deviceId), array_flip(['lat', 'lng', 'battery']));

    $reading = $this->validator->validate([...$payload, ...$overrides], $this->now);

    expect($reading)->toBeInstanceOf(ReadingData::class)
        ->and($reading->lat)->toBeNull()
        ->and($reading->lng)->toBeNull()
        ->and($reading->battery)->toBeNull();
})->with([
    'omitted' => [[]],
    'null' => [['lat' => null, 'lng' => null, 'battery' => null]],
]);

it('accepts boundary values', function (string $field, mixed $value): void {
    expect($this->validator->validate(readingPayload($this->deviceId, [$field => $value]), $this->now))
        ->toBeInstanceOf(ReadingData::class);
})->with([
    'recorded_at exactly 5 minutes ahead' => ['recorded_at', '2026-12-05T12:05:00Z'],
    'recorded_at without fractions' => ['recorded_at', '2026-12-05T11:00:00+00:00'],
    'recorded_at with microseconds' => ['recorded_at', '2026-12-05T11:00:00.123456Z'],
    'lowest temperature' => ['temperature', -50],
    'highest temperature' => ['temperature', 80],
    'lowest latitude' => ['lat', -90],
    'highest longitude' => ['lng', 180],
    'empty battery' => ['battery', 0],
    'full battery' => ['battery', 100],
]);

it('rejects an invalid field', function (string $field, mixed $value): void {
    $errors = $this->validator->validate(readingPayload($this->deviceId, [$field => $value]), $this->now);

    expect($errors)->toBeInstanceOf(MessageBag::class)
        ->and($errors->keys())->toBe([$field]);
})->with([
    'device_id not a uuid' => ['device_id', 'sensor-1'],
    'reading_id not a uuid' => ['reading_id', '12345'],
    'reading_id not a string' => ['reading_id', 12345],
    'recorded_at without offset' => ['recorded_at', '2026-12-05T11:00:00'],
    'recorded_at as a date only' => ['recorded_at', '2026-12-05'],
    'recorded_at as unix time' => ['recorded_at', 1796467200],
    'recorded_at impossible date' => ['recorded_at', '2026-02-30T11:00:00Z'],
    'recorded_at over 5 minutes ahead' => ['recorded_at', '2026-12-05T12:05:00.001Z'],
    'temperature too low' => ['temperature', -50.01],
    'temperature too high' => ['temperature', 80.01],
    'temperature not numeric' => ['temperature', 'warm'],
    'latitude too high' => ['lat', 90.5],
    'longitude too low' => ['lng', -180.5],
    'battery above 100' => ['battery', 101],
    'battery below 0' => ['battery', -1],
    'battery not an integer' => ['battery', 50.5],
]);

it('rejects a reading without a required field', function (string $field): void {
    $payload = readingPayload($this->deviceId);
    unset($payload[$field]);

    $errors = $this->validator->validate($payload, $this->now);

    expect($errors)->toBeInstanceOf(MessageBag::class)
        ->and($errors->keys())->toBe([$field]);
})->with(['device_id', 'reading_id', 'recorded_at', 'temperature']);

it('rejects a reading that is not an object', function (mixed $item): void {
    $errors = $this->validator->validate($item, $this->now);

    expect($errors)->toBeInstanceOf(MessageBag::class)
        ->and($errors->keys())->toBe(['reading']);
})->with(['a string' => ['reading'], 'a number' => [42], 'null' => [null]]);
