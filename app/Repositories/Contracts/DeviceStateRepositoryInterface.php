<?php

namespace App\Repositories\Contracts;

use App\Support\Data\DeviceState;
use App\Support\Data\ReadingData;
use Carbon\CarbonInterface;

/**
 * Live device state in Redis. Keys use the globally unique device ID; the
 * caller authorizes access through the tenant-scoped database first.
 */
interface DeviceStateRepositoryInterface
{
    /**
     * Atomically record that a reading was received at `$receivedAt`:
     * last-seen only moves forward, the reading fields are replaced only by
     * a reading with a later (recorded_at, reading_id), and the silent flag
     * is cleared when last-seen moves.
     */
    public function recordReading(ReadingData $reading, CarbonInterface $receivedAt): void;

    public function find(string $deviceId): ?DeviceState;

    /**
     * Devices last seen before `$cutoff`, as device ID => last-seen in
     * microseconds since the epoch, oldest first.
     *
     * @return array<string, int>
     */
    public function seenBefore(CarbonInterface $cutoff, int $limit): array;

    /**
     * Atomically set the device's silent flag, only if it is not set yet and
     * the device was not seen again since `$lastSeenMicros`. True for the
     * single caller that wins the claim.
     */
    public function claimSilence(string $deviceId, int $lastSeenMicros): bool;

    public function releaseSilence(string $deviceId): void;

    /**
     * Drop every key of a device that no longer exists.
     */
    public function forget(string $deviceId): void;
}
