<?php

use App\Jobs\ProcessMqttReadingJob;
use App\Services\MqttMessageHandler;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
    Log::spy();

    $this->handler = new MqttMessageHandler;
    $this->deviceId = fake()->uuid();
    $this->receivedAt = CarbonImmutable::parse('2026-12-05T10:00:00.25Z');
});

function expectDropped(string $reason): void
{
    Queue::assertNothingPushed();
    Log::shouldHaveReceived('warning')
        ->once()
        ->withArgs(fn (string $message, array $context): bool => $message === 'MQTT message dropped' && $context['reason'] === $reason);
}

it('queues a reading for ingestion on the readings queue', function (): void {
    $payload = readingPayload($this->deviceId);

    $this->handler->handle("devices/{$this->deviceId}/readings", json_encode($payload), $this->receivedAt);

    Queue::assertPushedOn('readings', ProcessMqttReadingJob::class, fn (ProcessMqttReadingJob $job): bool => $job->topicDeviceId === $this->deviceId
        && $job->payload === $payload
        && $job->receivedAt->equalTo($this->receivedAt));
});

it('drops malformed JSON', function (): void {
    $this->handler->handle("devices/{$this->deviceId}/readings", '{"reading_id": ', $this->receivedAt);

    expectDropped('malformed_json');
});

it('drops JSON that is not an object', function (string $message): void {
    $this->handler->handle("devices/{$this->deviceId}/readings", $message, $this->receivedAt);

    expectDropped('not_a_json_object');
})->with(['a number' => ['42'], 'a string' => ['"hot"'], 'a list' => ['[1, 2]'], 'null' => ['null']]);

it('drops messages on an unexpected topic', function (string $topic): void {
    $this->handler->handle($topic, json_encode(readingPayload($this->deviceId)), $this->receivedAt);

    expectDropped('unexpected_topic');
})->with(['devices/abc/status', 'devices/a/b/readings', 'readings']);
