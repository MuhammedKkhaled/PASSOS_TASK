<?php

namespace App\Repositories\Eloquent;

use App\Enums\ReadingSource;
use App\Models\Device;
use App\Models\Reading;
use App\Repositories\Contracts\ReadingRepositoryInterface;
use App\Support\Data\ReadingData;
use Carbon\CarbonInterface;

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
}
