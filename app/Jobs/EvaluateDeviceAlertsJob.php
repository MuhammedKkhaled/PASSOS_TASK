<?php

namespace App\Jobs;

use App\Services\AlertEvaluationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Evaluates the temperature-alert rule for one device, for the readings
 * that one ingestion call actually inserted. Dispatched by
 * ReadingIngestionService after the insert commits. Safe to retry.
 */
class EvaluateDeviceAlertsJob implements ShouldQueue
{
    use Queueable;

    /**
     * Seconds to wait before each retry.
     *
     * @var list<int>
     */
    public array $backoff = [1, 5, 15];

    /**
     * @param  list<string>  $readingIds  reading_ids inserted by one ingestion call
     */
    public function __construct(
        public readonly string $deviceId,
        public readonly array $readingIds,
    ) {
        $this->onQueue('alerts');
    }

    public function handle(AlertEvaluationService $evaluation): void
    {
        $evaluation->evaluate($this->deviceId, $this->readingIds);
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
