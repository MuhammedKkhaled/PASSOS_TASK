<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ReadingSource;
use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\V1\StoreReadingBatchRequest;
use App\Http\Resources\ReadingBatchResultResource;
use App\Services\ReadingIngestionService;
use Illuminate\Http\JsonResponse;

/**
 * Backfill endpoint: a device uploads up to 500 readings at once, for
 * example after it lost connectivity. Always 200, with a status for each
 * reading, so a client can safely retry the whole batch.
 */
class ReadingBatchController extends ApiController
{
    public function __construct(private readonly ReadingIngestionService $ingestion) {}

    public function __invoke(StoreReadingBatchRequest $request): JsonResponse
    {
        $result = $this->ingestion->ingest($request->device(), $request->validated('readings'), ReadingSource::Http);

        return $this->success(new ReadingBatchResultResource($result), 'Readings processed.');
    }
}
