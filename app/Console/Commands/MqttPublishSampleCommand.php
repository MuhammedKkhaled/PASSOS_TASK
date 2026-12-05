<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Device;
use App\Repositories\Contracts\DeviceRepositoryInterface;
use App\Services\MqttDeviceCredentials;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Exceptions\MqttClientException;
use PhpMqtt\Client\MqttClient;

/**
 * Development tool: publishes sample readings as a real device would, with
 * the device's own broker credentials, so the broker ACL applies.
 */
class MqttPublishSampleCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'mqtt:publish-sample
        {--device= : ID of the device to publish as (default: the first active device)}
        {--count=5 : Number of readings, one minute apart, ending now}
        {--above : Make every temperature higher than the company threshold}
        {--duplicate : Publish every reading twice with the same reading_id}
        {--shuffle : Publish in random order, so recorded_at arrives out of order}
        {--interval=0 : Seconds to wait between messages}';

    /**
     * @var string
     */
    protected $description = 'Publish sample temperature readings over MQTT as a device';

    public function handle(DeviceRepositoryInterface $devices, MqttDeviceCredentials $credentials): int
    {
        $count = (int) $this->option('count');
        $interval = (float) $this->option('interval');

        if ($count < 1 || $interval < 0) {
            $this->components->error('--count must be at least 1 and --interval must not be negative.');

            return self::INVALID;
        }

        $device = $this->resolveDevice($devices);

        if ($device === null) {
            return self::FAILURE;
        }

        $readings = $this->sampleReadings($device, $count);
        $messages = $this->option('duplicate') ? array_merge(...array_map(fn (array $reading): array => [$reading, $reading], $readings)) : $readings;

        if ($this->option('shuffle')) {
            shuffle($messages);
        }

        try {
            $this->publish($device, $credentials, $messages, $interval);
        } catch (MqttClientException $exception) {
            $this->components->error("Publishing failed: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $this->table(
            ['reading_id', 'recorded_at', 'temperature'],
            array_map(fn (array $message): array => [$message['reading_id'], $message['recorded_at'], $message['temperature']], $messages),
        );
        $this->components->info(sprintf('Published %d message(s) to [devices/%s/readings].', count($messages), $device->id));

        return self::SUCCESS;
    }

    private function resolveDevice(DeviceRepositoryInterface $devices): ?Device
    {
        $deviceId = $this->option('device');
        $device = is_string($deviceId)
            ? (Str::isUuid($deviceId) ? $devices->findAcrossTenants($deviceId) : null)
            : $devices->activeAcrossTenants()->first()?->load('tenant');

        if ($device === null) {
            $this->components->error(is_string($deviceId) ? "Device [{$deviceId}] not found." : 'No active device found. Run the seeder first.');
        }

        return $device;
    }

    /**
     * @return list<array{device_id: string, reading_id: string, recorded_at: string, temperature: float, lat: float, lng: float, battery: int}>
     */
    private function sampleReadings(Device $device, int $count): array
    {
        /** @var Company $company */
        $company = $device->tenant;
        $threshold = (float) $company->alert_threshold;
        $now = CarbonImmutable::now();
        $readings = [];

        for ($minutesAgo = $count - 1; $minutesAgo >= 0; $minutesAgo--) {
            $temperature = $this->option('above')
                ? min($threshold + $this->randomBetween(0.5, 4), 80)
                : max($threshold - $this->randomBetween(1, 5), -50);

            $readings[] = [
                'device_id' => $device->id,
                'reading_id' => (string) Str::uuid(),
                'recorded_at' => $now->subMinutes($minutesAgo)->toIso8601ZuluString('millisecond'),
                'temperature' => round($temperature, 2),
                'lat' => round(30.0444 + $this->randomBetween(-0.05, 0.05), 6),
                'lng' => round(31.2357 + $this->randomBetween(-0.05, 0.05), 6),
                'battery' => random_int(20, 100),
            ];
        }

        return $readings;
    }

    private function randomBetween(float $min, float $max): float
    {
        return $min + (random_int(0, 1_000_000) / 1_000_000) * ($max - $min);
    }

    /**
     * Publish with QoS 1 and wait for the broker to acknowledge each message.
     *
     * @param  list<array<string, mixed>>  $messages
     *
     * @throws MqttClientException
     */
    private function publish(Device $device, MqttDeviceCredentials $credentials, array $messages, float $interval): void
    {
        $client = new MqttClient(
            (string) config('mqtt-client.connections.default.host'),
            (int) config('mqtt-client.connections.default.port'),
            'sample-publisher-'.Str::lower(Str::random(8)),
            MqttClient::MQTT_3_1_1,
        );

        $client->connect(
            (new ConnectionSettings)
                ->setUsername($credentials->usernameFor($device))
                ->setPassword($credentials->passwordFor($device)),
            true,
        );

        $topic = "devices/{$device->id}/readings";

        foreach ($messages as $position => $message) {
            if ($position > 0 && $interval > 0) {
                usleep((int) ($interval * 1_000_000));
            }

            $client->publish($topic, json_encode($message, JSON_THROW_ON_ERROR), MqttClient::QOS_AT_LEAST_ONCE);
            $client->loop(true, true, 10);
        }

        $client->disconnect();
    }
}
