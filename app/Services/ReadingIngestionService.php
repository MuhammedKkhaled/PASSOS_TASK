<?php

namespace App\Services;

use App\Enums\ReadingSource;
use App\Jobs\EvaluateDeviceAlertsJob;
use App\Models\Device;
use App\Repositories\Contracts\ReadingRepositoryInterface;
use App\Support\Data\IngestItemResult;
use App\Support\Data\IngestResult;
use App\Support\Data\ReadingData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\MessageBag;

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
     * The reading_id of an invalid item, echoed back so the client can match
     * the result, when it was submitted as a string.
     */
    private function submittedReadingId(mixed $item): ?string
    {
        return is_array($item) && is_string($item['reading_id'] ?? null) ? $item['reading_id'] : null;
    }
}
