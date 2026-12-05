<?php

namespace App\Jobs;

use App\Services\AlertDeliveryService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Delivers one alert. Dispatched after the alert's transaction commits,
 * and again by alerts:redispatch-stale if the alert is still pending.
 *
 * Unique per alert, so the sweeper cannot queue a second copy while one is
 * queued or waiting to retry.
 */
class DeliverAlertJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * @var int
     */
    public $tries = 3;

    /**
     * Seconds the unique lock may outlive a crashed worker.
     *
     * @var int
     */
    public $uniqueFor = 600;

    public function __construct(public readonly int $alertId)
    {
        $this->onQueue('notifications');
    }

    /**
     * Seconds to wait before each retry.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 90];
    }

    public function handle(AlertDeliveryService $delivery): void
    {
        $delivery->deliver($this->alertId);
    }

    public function failed(?Throwable $exception): void
    {
        app(AlertDeliveryService::class)->markFailed($this->alertId, $exception);
    }

    public function uniqueId(): string
    {
        return (string) $this->alertId;
    }

    /**
     * Horizon tags, to trace one alert.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        return ['alert:'.$this->alertId];
    }
}
