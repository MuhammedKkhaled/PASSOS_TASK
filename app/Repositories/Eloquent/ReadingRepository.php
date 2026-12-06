<?php

namespace App\Repositories\Eloquent;

use App\Enums\ReadingSource;
use App\Models\Device;
use App\Models\Reading;
use App\Repositories\Contracts\ReadingRepositoryInterface;
use App\Support\Data\ReadingData;
use App\Support\Data\TemperatureRun;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ReadingRepository implements ReadingRepositoryInterface
{
    /**
     * Rows per INSERT statement. 500 rows × 10 columns stays far below
     * Postgres' 65,535 bind-parameter limit.
     */
    public const int CHUNK_SIZE = 500;

    /**
     * @var list<string>
     */
    private const array COLUMNS = [
        'tenant_id',
        'device_id',
        'reading_id',
        'recorded_at',
        'received_at',
        'temperature',
        'lat',
        'lng',
        'battery',
        'source',
    ];

    /**
     * Uses `INSERT … ON CONFLICT (reading_id) DO NOTHING RETURNING reading_id`,
     * so the unique index decides which copy wins, even between concurrent
     * writers, and the caller learns exactly which rows are new.
     *
     * Rows are inserted in reading_id order, so two concurrent batches with
     * overlapping IDs take the index locks in the same order and cannot
     * deadlock. tenant_id comes from the device, not from the tenancy
     * context, because a raw insert bypasses BelongsToTenant.
     *
     * Callers that insert more than one chunk should wrap the call in a
     * transaction, so a failure cannot leave some chunks stored.
     *
     * @param  list<ReadingData>  $readings
     * @return list<string>
     */
    public function insertIgnoringDuplicates(Device $device, array $readings, ReadingSource $source, CarbonInterface $receivedAt): array
    {
        usort($readings, fn (ReadingData $a, ReadingData $b): int => strcmp($a->readingId, $b->readingId));

        $connection = (new Reading)->getConnection();
        $dateFormat = (new Reading)->getDateFormat();
        $rowPlaceholder = '('.implode(', ', array_fill(0, count(self::COLUMNS), '?')).')';
        $inserted = [];

        foreach (array_chunk($readings, self::CHUNK_SIZE) as $chunk) {
            $bindings = [];

            foreach ($chunk as $reading) {
                array_push(
                    $bindings,
                    $device->tenant_id,
                    $device->id,
                    $reading->readingId,
                    $reading->recordedAt->format($dateFormat),
                    $receivedAt->format($dateFormat),
                    $reading->temperature,
                    $reading->lat,
                    $reading->lng,
                    $reading->battery,
                    $source->value,
                );
            }

            $sql = sprintf(
                'insert into readings (%s) values %s on conflict (reading_id) do nothing returning reading_id',
                implode(', ', self::COLUMNS),
                implode(', ', array_fill(0, count($chunk), $rowPlaceholder)),
            );

            $rows = $connection->select($sql, $bindings, useReadPdo: false);

            array_push($inserted, ...array_map(fn (object $row): string => $row->reading_id, $rows));
        }

        return $inserted;
    }

    public function findLatest(Device $device): ?Reading
    {
        return $this->forDevice($device)->orderByDesc('recorded_at')->orderByDesc('reading_id')->first();
    }

    public function lastReceivedAt(Device $device): ?CarbonImmutable
    {
        return $this->forDevice($device)->orderByDesc('received_at')->first()?->received_at;
    }

    /**
     * @param  list<string>  $readingIds
     * @return Collection<int, Reading>
     */
    public function findAboveThreshold(Device $device, array $readingIds, string $threshold): Collection
    {
        return $this->forDevice($device)
            ->whereIn('reading_id', $readingIds)
            ->where('temperature', '>', $threshold)
            ->orderBy('recorded_at')
            ->orderBy('reading_id')
            ->get();
    }

    /**
     * Finds the nearest at-or-below-threshold reading on each side of
     * `$reading`; everything strictly between them is the run. Each lookup
     * walks the (device_id, recorded_at, reading_id) index.
     */
    public function findRun(Device $device, Reading $reading, string $threshold): TemperatureRun
    {
        $previousBelow = $this->forDevice($device)
            ->where('temperature', '<=', $threshold)
            ->whereRaw('(recorded_at, reading_id) < (?, ?)', $this->keyOf($reading))
            ->orderByDesc('recorded_at')
            ->orderByDesc('reading_id')
            ->first();

        $nextBelow = $this->forDevice($device)
            ->where('temperature', '<=', $threshold)
            ->whereRaw('(recorded_at, reading_id) > (?, ?)', $this->keyOf($reading))
            ->orderBy('recorded_at')
            ->orderBy('reading_id')
            ->first();

        $bounds = new TemperatureRun($previousBelow, $nextBelow, $reading, $reading, 1, (string) $reading->temperature);

        /** @var object{length: int, peak: string} $stats */
        $stats = $this->withinRun($device, $bounds)
            ->toBase()
            ->selectRaw('count(*) as length, max(temperature) as peak')
            ->first();

        return new TemperatureRun(
            previousBelow: $previousBelow,
            nextBelow: $nextBelow,
            first: $this->findRunReadingAt($device, $bounds, 0) ?? $reading,
            last: $this->withinRun($device, $bounds)->orderByDesc('recorded_at')->orderByDesc('reading_id')->first() ?? $reading,
            length: (int) $stats->length,
            peakTemperature: number_format((float) $stats->peak, 2, '.', ''),
        );
    }

    public function findRunReadingAt(Device $device, TemperatureRun $run, int $position): ?Reading
    {
        return $this->withinRun($device, $run)
            ->orderBy('recorded_at')
            ->orderBy('reading_id')
            ->offset($position)
            ->first();
    }

    public function findFirstRunReadingFrom(Device $device, TemperatureRun $run, Reading $from, CarbonInterface $notBefore): ?Reading
    {
        return $this->withinRun($device, $run)
            ->whereRaw('(recorded_at, reading_id) >= (?, ?)', $this->keyOf($from))
            ->where('recorded_at', '>=', $notBefore->format((new Reading)->getDateFormat()))
            ->orderBy('recorded_at')
            ->orderBy('reading_id')
            ->first();
    }

    /**
     * @return Builder<Reading>
     */
    private function forDevice(Device $device): Builder
    {
        return Reading::query()->where('device_id', $device->id);
    }

    /**
     * @return Builder<Reading>
     */
    private function withinRun(Device $device, TemperatureRun $run): Builder
    {
        return $this->forDevice($device)
            ->when($run->previousBelow, fn (Builder $query, Reading $below) => $query->whereRaw('(recorded_at, reading_id) > (?, ?)', $this->keyOf($below)))
            ->when($run->nextBelow, fn (Builder $query, Reading $below) => $query->whereRaw('(recorded_at, reading_id) < (?, ?)', $this->keyOf($below)));
    }

    /**
     * The reading's sort key as bindings, keeping microseconds and the UTC
     * offset (Laravel's default date binding format drops both).
     *
     * @return array{0: string, 1: string}
     */
    private function keyOf(Reading $reading): array
    {
        return [$reading->recorded_at->format($reading->getDateFormat()), $reading->reading_id];
    }
}
