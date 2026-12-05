<?php

namespace App\Support\Data;

use App\Models\Reading;

/**
 * A maximal run of a device's consecutive above-threshold readings, ordered
 * by (recorded_at, reading_id). `previousBelow` and `nextBelow` are the
 * at-or-below-threshold readings on either side (null when the run reaches
 * the start or end of the device's history); every reading strictly between
 * them is in the run.
 */
final readonly class TemperatureRun
{
    public function __construct(
        public ?Reading $previousBelow,
        public ?Reading $nextBelow,
        public Reading $first,
        public Reading $last,
        public int $length,
        public string $peakTemperature,
    ) {}

    public function contains(Reading $reading): bool
    {
        return self::compare($reading, $this->first) >= 0 && self::compare($reading, $this->last) <= 0;
    }

    /**
     * Order two readings the way the database does: by recorded_at, then
     * reading_id (lower-case UUID text sorts like Postgres' uuid type).
     */
    public static function compare(Reading $a, Reading $b): int
    {
        return [$a->recorded_at, $a->reading_id] <=> [$b->recorded_at, $b->reading_id];
    }
}
