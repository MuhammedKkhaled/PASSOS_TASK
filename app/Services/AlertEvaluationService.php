<?php

namespace App\Services;

use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Jobs\DeliverAlertJob;
use App\Models\Alert;
use App\Models\Company;
use App\Models\Device;
use App\Models\Reading;
use App\Repositories\Contracts\AlertRepositoryInterface;
use App\Repositories\Contracts\DeviceRepositoryInterface;
use App\Repositories\Contracts\ReadingRepositoryInterface;
use App\Support\Data\TemperatureRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Applies the temperature rule (plan §3.3) to newly inserted readings.
 *
 * Works on the recorded_at timeline, never arrival order, so out-of-order
 * and backfilled readings give the same alerts as live ones:
 *
 * - An episode is a maximal run of consecutive above-threshold readings
 *   (strictly above the company threshold). It raises an alert once it is
 *   `consecutive_readings` long, at its 3rd reading.
 * - A run that overlaps an existing alert's episode only extends that
 *   alert, so one episode never raises two alerts.
 * - Two temperature alerts of a device never trigger less than
 *   `cooldown_minutes` apart, in either direction. When the 3rd reading of
 *   a new episode falls inside a cooldown, the alert moves to the episode's
 *   first later reading that is outside every cooldown, so a long episode
 *   is still reported.
 *
 * Known limitation: a late below-threshold reading that splits an already
 * alerted run does not retract the alert.
 */
class AlertEvaluationService
{
    public function __construct(
        private readonly DeviceRepositoryInterface $devices,
        private readonly ReadingRepositoryInterface $readings,
        private readonly AlertRepositoryInterface $alerts,
    ) {}

    /**
     * Evaluate the device for the given newly inserted readings. Runs in a
     * transaction that holds a lock on the device row, so evaluations of
     * one device never interleave. Safe to repeat: re-evaluating a reading
     * only extends the alert it already raised.
     *
     * @param  list<string>  $readingIds
     */
    public function evaluate(string $deviceId, array $readingIds): void
    {
        DB::transaction(function () use ($deviceId, $readingIds): void {
            $device = $this->devices->lockForAlertEvaluation($deviceId);

            if ($device === null) {
                return;
            }

            /** @var Company $company */
            $company = $device->tenant;
            $threshold = (string) $company->alert_threshold;

            /** @var list<TemperatureRun> $runs */
            $runs = [];

            foreach ($this->readings->findAboveThreshold($device, $readingIds, $threshold) as $reading) {
                if ($this->isInAnyRun($reading, $runs)) {
                    continue;
                }

                $run = $this->readings->findRun($device, $reading, $threshold);
                $runs[] = $run;

                if ($run->length >= $this->requiredReadings()) {
                    $this->applyRun($device, $run, $threshold);
                }
            }
        });
    }

    /**
     * @param  list<TemperatureRun>  $runs
     */
    private function isInAnyRun(Reading $reading, array $runs): bool
    {
        foreach ($runs as $run) {
            if ($run->contains($reading)) {
                return true;
            }
        }

        return false;
    }

    private function applyRun(Device $device, TemperatureRun $run, string $threshold): void
    {
        $existing = $this->alerts->findOverlappingTemperatureEpisode($device, $run->first->recorded_at, $run->last->recorded_at);

        if ($existing !== null) {
            $this->extendEpisode($existing, $run);

            return;
        }

        $trigger = $this->findTriggerReading($device, $run);

        if ($trigger === null) {
            return;
        }

        $alert = $this->alerts->createForDevice($device, [
            'type' => AlertType::TemperatureHigh,
            'status' => AlertStatus::Pending,
            'threshold' => $threshold,
            'trigger_reading_id' => $trigger->reading_id,
            'dedupe_key' => $trigger->reading_id,
            'episode_started_at' => $run->first->recorded_at,
            'episode_ended_at' => $run->last->recorded_at,
            'triggered_at' => $trigger->recorded_at,
            'peak_temperature' => $run->peakTemperature,
        ]);

        Log::info('Temperature alert raised', [
            'alert_id' => $alert->id,
            'tenant_id' => $alert->tenant_id,
            'device_id' => $device->id,
            'triggered_at' => $alert->triggered_at->toIso8601String(),
            'threshold' => $threshold,
            'peak_temperature' => $run->peakTemperature,
        ]);

        DeliverAlertJob::dispatch($alert->id)->afterCommit();
    }

    private function extendEpisode(Alert $alert, TemperatureRun $run): void
    {
        if ($run->first->recorded_at->lessThan($alert->episode_started_at)) {
            $alert->episode_started_at = $run->first->recorded_at;
        }

        if ($run->last->recorded_at->greaterThan($alert->episode_ended_at)) {
            $alert->episode_ended_at = $run->last->recorded_at;
        }

        if ((float) $run->peakTemperature > (float) $alert->peak_temperature) {
            $alert->peak_temperature = $run->peakTemperature;
        }

        $alert->save();
    }

    /**
     * The run's 3rd reading, or, when that falls within the cooldown of
     * another temperature alert, the first later reading of the run that is
     * outside every cooldown. Null when there is none (yet).
     */
    private function findTriggerReading(Device $device, TemperatureRun $run): ?Reading
    {
        $cooldownMinutes = (int) config('alerts.cooldown_minutes');
        $candidate = $this->readings->findRunReadingAt($device, $run, $this->requiredReadings() - 1);

        while ($candidate !== null) {
            $conflict = $this->alerts->latestTemperatureTriggerWithin($device, $candidate->recorded_at, $cooldownMinutes);

            if ($conflict === null) {
                return $candidate;
            }

            $candidate = $this->readings->findFirstRunReadingFrom($device, $run, $candidate, $conflict->addMinutes($cooldownMinutes));
        }

        return null;
    }

    private function requiredReadings(): int
    {
        return (int) config('alerts.consecutive_readings');
    }
}
