<?php

namespace App\Support\Data;

use App\Enums\IngestStatus;

/**
 * The outcome for one submitted reading, keyed by its position in the
 * submitted list.
 */
final readonly class IngestItemResult
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public int $index,
        public ?string $readingId,
        public IngestStatus $status,
        public array $errors = [],
    ) {}

    public static function accepted(int $index, string $readingId): self
    {
        return new self($index, $readingId, IngestStatus::Accepted);
    }

    public static function duplicate(int $index, string $readingId): self
    {
        return new self($index, $readingId, IngestStatus::Duplicate);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function invalid(int $index, ?string $readingId, array $errors): self
    {
        return new self($index, $readingId, IngestStatus::Invalid, $errors);
    }
}
