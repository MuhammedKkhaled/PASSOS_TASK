<?php

namespace App\Jobs;

use App\Enums\IngestStatus;
use App\Enums\ReadingSource;
use App\Models\Company;
use App\Models\Device;
use App\Repositories\Contracts\DeviceRepositoryInterface;
use App\Services\ReadingIngestionService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Ingests one reading received over MQTT. Queued by MqttMessageHandler.
 *
 * There is no HTTP principal here, so the job finds the device across
 * tenants, checks that the topic and the payload name the same active
 * device, then runs the shared ingestion inside that device's tenant.
 * Retrying is safe: a reading that was already stored becomes `duplicate`.
 */
class ProcessMqttReadingJob implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds to wait before each retry.
     *
     * @var list<int>
     */
    public array $backoff = [1, 5, 15];

    /**
     * @param  string  $topicDeviceId  the device ID taken from the topic devices/{id}/readings
     * @param  array<string, mixed>  $payload  the decoded message
     */
    public function __construct(
        public readonly string $topicDeviceId,
        public readonly array $payload,
        public readonly CarbonImmutable $receivedAt,
    ) {
        $this->onQueue('readings');
    }

    public function handle(DeviceRepositoryInterface $devices, ReadingIngestionService $ingestion): void
    {
        $device = $this->resolveDevice($devices);

        if ($device === null) {
            return;
        }

        /** @var Company $company */
        $company = $device->tenant;

        $result = $company->run(fn () => $ingestion->ingest($device, [$this->payload], ReadingSource::Mqtt, $this->receivedAt));
        $outcome = $result->items[0];

        if ($outcome->status === IngestStatus::Invalid) {
            $this->reject('invalid_reading', ['errors' => $outcome->errors]);
        }
    }

    /**
     * Horizon tags, to trace one device's pipeline.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        return ['device:'.$this->topicDeviceId];
    }

    /**
     * The active device that both the topic and the payload name, or null
     * (after logging why) when there is none.
     */
    private function resolveDevice(DeviceRepositoryInterface $devices): ?Device
    {
        if (! Str::isUuid($this->topicDeviceId)) {
            $this->reject('invalid_topic_device_id');

            return null;
        }

        $payloadDeviceId = $this->payload['device_id'] ?? null;

        if (is_string($payloadDeviceId) && strtolower($payloadDeviceId) !== strtolower($this->topicDeviceId)) {
            $this->reject('device_mismatch', ['payload_device_id' => $payloadDeviceId]);

            return null;
        }

        $device = $devices->findAcrossTenants($this->topicDeviceId);

        if ($device === null) {
            $this->reject('unknown_device');

            return null;
        }

        if (! $device->is_active) {
            $this->reject('inactive_device');

            return null;
        }

        return $device;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function reject(string $reason, array $context = []): void
    {
        $readingId = $this->payload['reading_id'] ?? null;

        Log::warning('MQTT reading rejected', [
            'reason' => $reason,
            'topic_device_id' => $this->topicDeviceId,
            'reading_id' => is_string($readingId) ? $readingId : null,
            ...$context,
        ]);
    }
}
