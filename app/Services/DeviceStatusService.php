<?php

namespace App\Services;

use App\Enums\DeviceConnectivity;
use App\Models\Device;
use App\Repositories\Contracts\DeviceStateRepositoryInterface;
use App\Repositories\Contracts\ReadingRepositoryInterface;
use App\Support\Data\DeviceState;
use App\Support\Data\DeviceStatus;
use App\Support\Data\ReadingData;
use Carbon\CarbonImmutable;

class DeviceStatusService
{
    public function __construct(
        private readonly DeviceStateRepositoryInterface $states,
        private readonly ReadingRepositoryInterface $readings,
    ) {}

    /**
     * Online while the last reading was received at most
     * `devices.offline_after_minutes` ago. Reads Redis; on a cold cache it
     * rebuilds the state from the database and writes it back.
     */
    public function statusFor(Device $device): DeviceStatus
    {
        $state = $this->states->find($device->id) ?? $this->warmFromDatabase($device);

        return new DeviceStatus($device->id, $this->connectivity($state), $state);
    }

    private function connectivity(?DeviceState $state): DeviceConnectivity
    {
        if ($state === null) {
            return DeviceConnectivity::Offline;
        }

        $offlineAfter = CarbonImmutable::now()->subMinutes((int) config('devices.offline_after_minutes'));

        return $state->lastSeenAt->greaterThanOrEqualTo($offlineAfter)
            ? DeviceConnectivity::Online
            : DeviceConnectivity::Offline;
    }

    private function warmFromDatabase(Device $device): ?DeviceState
    {
        $latest = $this->readings->findLatest($device);
        $lastReceivedAt = $this->readings->lastReceivedAt($device);

        if ($latest === null || $lastReceivedAt === null) {
            return null;
        }

        $this->states->recordReading(ReadingData::fromModel($latest), $lastReceivedAt);

        return $this->states->find($device->id);
    }
}
