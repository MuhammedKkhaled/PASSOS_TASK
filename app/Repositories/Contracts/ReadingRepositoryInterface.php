<?php

namespace App\Repositories\Contracts;

use App\Enums\ReadingSource;
use App\Models\Device;
use App\Support\Data\ReadingData;
use Carbon\CarbonInterface;

interface ReadingRepositoryInterface
{
    /**
     * Insert the readings for the device, silently skipping any reading_id
     * that is already stored (for any device or tenant).
     *
     * @param  list<ReadingData>  $readings
     * @return list<string> the reading_ids that this call actually inserted
     */
    public function insertIgnoringDuplicates(Device $device, array $readings, ReadingSource $source, CarbonInterface $receivedAt): array;
}
