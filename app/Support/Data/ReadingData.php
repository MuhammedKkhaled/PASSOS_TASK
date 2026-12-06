<?php

namespace App\Support\Data;

use App\Models\Reading;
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

    public static function fromModel(Reading $reading): self
    {
        return new self(
            deviceId: $reading->device_id,
            readingId: $reading->reading_id,
            recordedAt: $reading->recorded_at->utc(),
            temperature: (float) $reading->temperature,
            lat: $reading->lat === null ? null : (float) $reading->lat,
            lng: $reading->lng === null ? null : (float) $reading->lng,
            battery: $reading->battery,
        );
    }
}
