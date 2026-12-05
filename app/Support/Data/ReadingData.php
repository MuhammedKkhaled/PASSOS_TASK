<?php

namespace App\Support\Data;

use Carbon\CarbonImmutable;

/**
 * One reading that passed ReadingValidator. IDs are lower-cased (Postgres
 * returns uuids in lower case) and recorded_at is in UTC.
 */
final readonly class ReadingData
{
    public function __construct(
        public string $deviceId,
        public string $readingId,
        public CarbonImmutable $recordedAt,
        public float $temperature,
        public ?float $lat,
        public ?float $lng,
        public ?int $battery,
    ) {}
}
