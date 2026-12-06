<?php

namespace App\Services;

use App\Enums\ReadingSource;
use App\Jobs\EvaluateDeviceAlertsJob;
use App\Models\Device;
use App\Repositories\Contracts\DeviceStateRepositoryInterface;
use App\Repositories\Contracts\ReadingRepositoryInterface;
use App\Support\Data\IngestItemResult;
use App\Support\Data\IngestResult;
use App\Support\Data\ReadingData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\MessageBag;
use Throwable;

/**
 * The one ingestion path for readings, shared by MQTT and HTTP.
 *
 * Each reading ends up `invalid`, `duplicate` or `accepted`. Idempotency
 * comes from the unique readings.reading_id index, so a reading that is
 * delivered twice (MQTT redelivery, an HTTP retry, two workers at once)
 * is stored once and only the copy that was inserted reaches alert
 * evaluation.
 */
class ReadingIngestionService
{
    public function __construct(
        private readonly ReadingValidator $validator,
        private readonly ReadingRepositoryInterface $readings,
        private readonly DeviceStateRepositoryInterface $deviceStates,
    ) {}

    /**
     * @param  array<array-key, mixed>  $items  raw readings, in submission order
     * @param  CarbonImmutable|null  $receivedAt  when the server received them (defaults to now)
     */
    public function ingest(Device $device, array $items, ReadingSource $source, ?CarbonImmutable $receivedAt = null): IngestResult
    {
        $receivedAt ??= CarbonImmutable::now();

        /** @var array<int, IngestItemResult> $results */
        $results = [];

        /** @var array<string, array{index: int, reading: ReadingData}> $candidates */
        $candidates = [];

        foreach (array_values($items) as $index => $item) {
            $reading = $this->validator->validate($item, $receivedAt);

            if ($reading instanceof MessageBag) {
                $results[$index] = IngestItemResult::invalid($index, $this->submittedReadingId($item), $reading->toArray());
            } elseif ($reading->deviceId !== strtolower($device->id)) {
                $results[$index] = IngestItemResult::invalid($index, $reading->readingId, [
                    'device_id' => ['The device_id does not match the authenticated device.'],
                ]);
            } elseif (isset($candidates[$reading->readingId])) {
                $results[$index] = IngestItemResult::duplicate($index, $reading->readingId);
            } else {
                $candidates[$reading->readingId] = ['index' => $index, 'reading' => $reading];
            }
        }

        $insertedIds = $candidates === [] ? [] : $this->store($device, $candidates, $source, $receivedAt);
        $inserted = array_flip($insertedIds);

        $this->updateDeviceState(
            array_values(array_filter(array_column($candidates, 'reading'), fn (ReadingData $reading): bool => isset($inserted[$reading->readingId]))),
            $receivedAt,
        );

        foreach ($candidates as $readingId => $candidate) {
            $results[$candidate['index']] = isset($inserted[$readingId])
                ? IngestItemResult::accepted($candidate['index'], $readingId)
                : IngestItemResult::duplicate($candidate['index'], $readingId);
        }

        ksort($results);

        return new IngestResult(array_values($results));
    }

    /**
     * Insert the candidates and queue one alert evaluation for the rows that
     * were new. The insert runs in a transaction, so a failure part-way
     * through a multi-chunk insert stores nothing, and a retry cannot find
     * rows that were stored but never evaluated. The job is dispatched after
     * commit, so the worker always sees the rows.
     *
     * @param  array<string, array{index: int, reading: ReadingData}>  $candidates
     * @return list<string> the reading_ids that were inserted
     */
    private function store(Device $device, array $candidates, ReadingSource $source, CarbonImmutable $receivedAt): array
    {
        return DB::transaction(function () use ($device, $candidates, $source, $receivedAt): array {
            $insertedIds = $this->readings->insertIgnoringDuplicates(
                $device,
                array_column($candidates, 'reading'),
                $source,
                $receivedAt,
            );

            if ($insertedIds !== []) {
                EvaluateDeviceAlertsJob::dispatch($device->id, $insertedIds)->afterCommit();
            }

            return $insertedIds;
        });
    }

    /**
     * Record the newest inserted reading in the live device state, once the
     * readings are committed. Duplicates are skipped: a broker redelivery
     * does not prove the device is online. The state is a cache (the
     * database stays the source of truth), so a Redis failure is logged
     * instead of failing an ingestion that is already stored.
     *
     * @param  list<ReadingData>  $inserted
     */
    private function updateDeviceState(array $inserted, CarbonImmutable $receivedAt): void
    {
        if ($inserted === []) {
            return;
        }

        usort($inserted, fn (ReadingData $a, ReadingData $b): int => [$b->recordedAt, $b->readingId] <=> [$a->recordedAt, $a->readingId]);
        $newest = $inserted[0];

        DB::afterCommit(function () use ($newest, $receivedAt): void {
            try {
                $this->deviceStates->recordReading($newest, $receivedAt);
            } catch (Throwable $exception) {
                Log::warning('Device state update failed', [
                    'device_id' => $newest->deviceId,
                    'reading_id' => $newest->readingId,
                    'error' => $exception->getMessage(),
                ]);
            }
        });
    }

    /**
     * The reading_id of an invalid item, echoed back so the client can match
     * the result, when it was submitted as a string.
     */
    private function submittedReadingId(mixed $item): ?string
    {
        return is_array($item) && is_string($item['reading_id'] ?? null) ? $item['reading_id'] : null;
    }
}
