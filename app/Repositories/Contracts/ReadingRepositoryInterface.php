<?php

namespace App\Repositories\Contracts;

use App\Enums\ReadingSource;
use App\Models\Device;
use App\Models\Reading;
use App\Support\Data\ReadingData;
use App\Support\Data\TemperatureRun;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

interface ReadingRepositoryInterface
{
    /**
     * Insert the readings for the device, silently skipping any reading_id
     * that is already stored (for any device or tenant).
     *
     * @param  list<ReadingData>  $readings
     * @return list<string> the reading_ids that this call actually inserted
     */
    public function insertIgnoringDuplicates(Device $device, array $readings, ReadingSource $source, CarbonInterface $receivedAt): array;

    /**
     * The device's newest reading by (recorded_at, reading_id).
     */
    public function findLatest(Device $device): ?Reading;

    /**
     * When the server last received a reading from the device.
     */
    public function lastReceivedAt(Device $device): ?CarbonImmutable;

    /**
     * The given readings of the device whose temperature is above the
     * threshold, ordered by (recorded_at, reading_id).
     *
     * @param  list<string>  $readingIds
     * @return Collection<int, Reading>
     */
    public function findAboveThreshold(Device $device, array $readingIds, string $threshold): Collection;

    /**
     * The run of consecutive above-threshold readings that contains
     * `$reading`, which must itself be above the threshold.
     */
    public function findRun(Device $device, Reading $reading, string $threshold): TemperatureRun;

    /**
     * The run's reading at a zero-based position, or null if the run is
     * shorter.
     */
    public function findRunReadingAt(Device $device, TemperatureRun $run, int $position): ?Reading;

    /**
     * The run's first reading that is not before `$from` and whose
     * recorded_at is not earlier than `$notBefore`.
     */
    public function findFirstRunReadingFrom(Device $device, TemperatureRun $run, Reading $from, CarbonInterface $notBefore): ?Reading;
}
