<?php

use App\Enums\ReadingSource;
use App\Jobs\EvaluateDeviceAlertsJob;
use App\Jobs\ProcessMqttReadingJob;
use App\Models\Company;
use App\Models\Device;
use App\Models\Reading;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake([EvaluateDeviceAlertsJob::class]);
    Log::spy();

    $this->company = Company::factory()->create();
    $this->device = Device::factory()->for($this->company, 'tenant')->create();
    $this->receivedAt = CarbonImmutable::parse('2026-12-05T10:00:00.25Z');
    $this->travelTo($this->receivedAt);
});

/**
 * @param  array<string, mixed>  $payload
 */
function processMqttReading(string $topicDeviceId, array $payload, CarbonImmutable $receivedAt): void
{
    ProcessMqttReadingJob::dispatchSync($topicDeviceId, $payload, $receivedAt);
}

function expectRejected(string $reason): void
{
    expect(Reading::count())->toBe(0);
    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => $message === 'MQTT reading rejected' && $context['reason'] === $reason)
        ->once();
}

it('stores the reading as an MQTT reading in the device tenant', function (): void {
    $payload = readingPayload($this->device->id);

    processMqttReading($this->device->id, $payload, $this->receivedAt);

    $reading = Reading::sole();
    expect($reading->reading_id)->toBe($payload['reading_id'])
        ->and($reading->tenant_id)->toBe($this->company->id)
        ->and($reading->source)->toBe(ReadingSource::Mqtt)
        ->and($reading->received_at->equalTo($this->receivedAt))->toBeTrue()
        ->and(tenancy()->initialized)->toBeFalse();
    Queue::assertPushed(EvaluateDeviceAlertsJob::class, fn (EvaluateDeviceAlertsJob $job): bool => $job->readingIds === [$payload['reading_id']]);
});

it('stores a redelivered message once', function (): void {
    $payload = readingPayload($this->device->id);

    processMqttReading($this->device->id, $payload, $this->receivedAt);
    processMqttReading($this->device->id, $payload, $this->receivedAt->addSecond());

    expect(Reading::count())->toBe(1);
    Queue::assertPushed(EvaluateDeviceAlertsJob::class, 1);
});

it('rejects a payload that names another device than the topic', function (): void {
    $other = Device::factory()->for($this->company, 'tenant')->create();

    processMqttReading($this->device->id, readingPayload($other->id), $this->receivedAt);

    expectRejected('device_mismatch');
});

it('rejects a topic device ID that is not a uuid', function (): void {
    processMqttReading('sensor-1', readingPayload('sensor-1'), $this->receivedAt);

    expectRejected('invalid_topic_device_id');
});

it('rejects an unknown device', function (): void {
    $unknownId = fake()->uuid();

    processMqttReading($unknownId, readingPayload($unknownId), $this->receivedAt);

    expectRejected('unknown_device');
});

it('rejects an inactive device', function (): void {
    $this->device->update(['is_active' => false]);

    processMqttReading($this->device->id, readingPayload($this->device->id), $this->receivedAt);

    expectRejected('inactive_device');
});

it('logs a reading that fails validation', function (): void {
    processMqttReading($this->device->id, readingPayload($this->device->id, ['temperature' => 99]), $this->receivedAt);

    expectRejected('invalid_reading');
    Queue::assertNothingPushed();
});

it('finds the device even while another tenant is initialized', function (): void {
    tenancy()->initialize(Company::factory()->create());

    processMqttReading($this->device->id, readingPayload($this->device->id), $this->receivedAt);

    expect(Reading::query()->withoutGlobalScopes()->count())->toBe(1);
});
