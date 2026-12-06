<?php

namespace App\Services;

use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Jobs\DeliverAlertJob;
use App\Models\Alert;
use App\Models\Device;
use App\Repositories\Contracts\AlertRepositoryInterface;
use App\Repositories\Contracts\DeviceRepositoryInterface;
use App\Repositories\Contracts\DeviceStateRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Raises one `device_silent` alert per silence period for each device that
 * reported before but was not heard from for `devices.offline_after_minutes`.
 * Devices that never reported are not in the last-seen set, so they never
 * alert.
 *
 * Exactly one alert per silence, even with overlapping runs: the Redis
 * claim (silent flag set with NX, only if last-seen did not move) picks a
 * single winner, and the alerts' unique (device_id, type, dedupe_key) with
 * dedupe_key = last-seen in microseconds is the database backstop.
 */
class SilentDeviceDetector
{
    public function __construct(
        private readonly DeviceStateRepositoryInterface $states,
        private readonly DeviceRepositoryInterface $devices,
        private readonly AlertRepositoryInterface $alerts,
    ) {}

    /**
     * @return int the number of alerts raised
     */
    public function detect(): int
    {
        $silenceMinutes = (int) config('devices.offline_after_minutes');
        $cutoff = CarbonImmutable::now()->subMinutes($silenceMinutes);
        $raised = 0;

        foreach ($this->states->seenBefore($cutoff, (int) config('devices.silent_scan_limit')) as $deviceId => $lastSeenMicros) {
            if (! $this->states->claimSilence($deviceId, $lastSeenMicros)) {
                continue;
            }

            try {
                $raised += $this->raiseFor($deviceId, $lastSeenMicros, $silenceMinutes) ? 1 : 0;
            } catch (Throwable $exception) {
                // Let the next run try again.
                $this->states->releaseSilence($deviceId);

                throw $exception;
            }
        }

        return $raised;
    }

    private function raiseFor(string $deviceId, int $lastSeenMicros, int $silenceMinutes): bool
    {
        $device = $this->devices->findAcrossTenants($deviceId);

        if ($device === null) {
            $this->states->forget($deviceId);

            return false;
        }

        if (! $device->is_active) {
            return false;
        }

        $lastSeenAt = CarbonImmutable::createFromFormat('U.u', sprintf('%d.%06d', intdiv($lastSeenMicros, 1_000_000), $lastSeenMicros % 1_000_000));

        try {
            $alert = DB::transaction(fn (): Alert => $this->createAlert($device, $lastSeenMicros, $lastSeenAt, $silenceMinutes));
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        Log::info('Device silent alert raised', [
            'alert_id' => $alert->id,
            'tenant_id' => $alert->tenant_id,
            'device_id' => $device->id,
            'last_seen_at' => $lastSeenAt->toJSON(),
        ]);

        return true;
    }

    /**
     * The silence starts at the last reading received; the alert triggers
     * when the device crosses the offline threshold.
     */
    private function createAlert(Device $device, int $lastSeenMicros, CarbonImmutable $lastSeenAt, int $silenceMinutes): Alert
    {
        $alert = $this->alerts->createForDevice($device, [
            'type' => AlertType::DeviceSilent,
            'status' => AlertStatus::Pending,
            'dedupe_key' => (string) $lastSeenMicros,
            'episode_started_at' => $lastSeenAt,
            'triggered_at' => $lastSeenAt->addMinutes($silenceMinutes),
        ]);

        DeliverAlertJob::dispatch($alert->id)->afterCommit();

        return $alert;
    }
}
