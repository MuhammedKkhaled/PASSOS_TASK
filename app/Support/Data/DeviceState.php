<?php

namespace App\Support\Data;

use Carbon\CarbonImmutable;

/**
 * A device's live state as kept in Redis: when the server last received a
 * reading from it, and its newest reading by recorded_at.
 */
final readonly class DeviceState
{
    public function __construct(
        public CarbonImmutable $lastSeenAt,
        public string $lastReadingId,
        public CarbonImmutable $lastRecordedAt,
        public string $temperature,
        public ?string $lat,
        public ?string $lng,
        public ?int $battery,
    ) {}
}
