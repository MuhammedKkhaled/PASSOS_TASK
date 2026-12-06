<?php

namespace App\Repositories\Contracts;

use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Models\Alert;
use App\Models\Device;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;

interface AlertRepositoryInterface
{
    /**
     * Find an alert by ID in any tenant (delivery runs without a tenant
     * context when the stale sweeper queued it).
     */
    public function findAcrossTenants(int $id): ?Alert;

    /**
     * The device's oldest temperature alert whose episode overlaps
     * [$start, $end].
     */
    public function findOverlappingTemperatureEpisode(Device $device, CarbonInterface $start, CarbonInterface $end): ?Alert;

    /**
     * The latest triggered_at of the device's temperature alerts strictly
     * between `$moment - $minutes` and `$moment + $minutes`, or null.
     */
    public function latestTemperatureTriggerWithin(Device $device, CarbonInterface $moment, int $minutes): ?CarbonImmutable;

    /**
     * Create an alert for the device, in the device's tenant.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createForDevice(Device $device, array $attributes): Alert;

    /**
     * The device's alerts, newest first (keyset on id, backed by the
     * (device_id, id) index), optionally filtered. Reads the cursor from
     * the request's `cursor` parameter.
     *
     * @return CursorPaginator<int, Alert>
     */
    public function cursorForDevice(Device $device, int $perPage, ?AlertStatus $status = null, ?AlertType $type = null): CursorPaginator;

    /**
     * IDs of alerts in any tenant still pending although created before
     * `$createdBefore`, oldest first.
     *
     * @return list<int>
     */
    public function stalePendingIds(CarbonInterface $createdBefore, int $limit): array;
}
