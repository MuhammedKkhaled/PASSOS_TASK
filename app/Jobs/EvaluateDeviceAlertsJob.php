<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Evaluates the temperature-alert rule for one device, for the readings
 * that one ingestion call actually inserted. Dispatched by
 * ReadingIngestionService after the insert commits.
 *
 * The evaluation itself (row lock on the device, episode and cooldown
 * rules) is added in Phase 6 by AlertEvaluationService.
 */
class EvaluateDeviceAlertsJob implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $readingIds  reading_ids inserted by one ingestion call
     */
    public function __construct(
        public readonly string $deviceId,
        public readonly array $readingIds,
    ) {
        $this->onQueue('alerts');
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        //
    }

    /**
     * Horizon tags, to trace one device's pipeline.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        return ['device:'.$this->deviceId];
    }
}
