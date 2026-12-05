<?php

namespace App\Http\Resources;

use App\Enums\IngestStatus;
use App\Support\Data\IngestItemResult;
use App\Support\Data\IngestResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property IngestResult $resource
 */
class ReadingBatchResultResource extends JsonResource
{
    /**
     * A count per status, then one result per submitted reading, in
     * submission order. `errors` appears only on invalid readings.
     *
     * @return array{summary: array<string, int>, results: list<array<string, mixed>>}
     */
    public function toArray(Request $request): array
    {
        return [
            'summary' => $this->resource->summary(),
            'results' => array_map(fn (IngestItemResult $item): array => [
                'index' => $item->index,
                'reading_id' => $item->readingId,
                'status' => $item->status->value,
                ...($item->status === IngestStatus::Invalid ? ['errors' => $item->errors] : []),
            ], $this->resource->items),
        ];
    }
}
