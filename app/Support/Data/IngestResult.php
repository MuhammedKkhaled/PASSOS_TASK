<?php

namespace App\Support\Data;

use App\Enums\IngestStatus;

/**
 * The outcome of one ingestion call: a result for every submitted reading,
 * in submission order.
 */
final readonly class IngestResult
{
    /**
     * @param  list<IngestItemResult>  $items
     */
    public function __construct(public array $items) {}

    public function count(IngestStatus $status): int
    {
        return count(array_filter($this->items, fn (IngestItemResult $item): bool => $item->status === $status));
    }

    /**
     * The number of readings for every status, including zero counts.
     *
     * @return array<string, int>
     */
    public function summary(): array
    {
        $summary = [];

        foreach (IngestStatus::cases() as $status) {
            $summary[$status->value] = $this->count($status);
        }

        return $summary;
    }

    /**
     * @return list<string>
     */
    public function acceptedReadingIds(): array
    {
        $accepted = array_filter($this->items, fn (IngestItemResult $item): bool => $item->status === IngestStatus::Accepted);

        return array_values(array_map(fn (IngestItemResult $item): string => (string) $item->readingId, $accepted));
    }
}
