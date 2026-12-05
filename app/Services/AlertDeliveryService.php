<?php

namespace App\Services;

use App\Contracts\Notifiers\AlertNotifier;
use App\Enums\AlertStatus;
use App\Repositories\Contracts\AlertRepositoryInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends alerts through the configured AlertNotifier and records every
 * attempt on the alert row, which stays the source of truth (pending,
 * delivered or failed) whatever the queue does.
 */
class AlertDeliveryService
{
    public function __construct(
        private readonly AlertRepositoryInterface $alerts,
        private readonly AlertNotifier $notifier,
    ) {}

    /**
     * Make one delivery attempt. Does nothing for an alert that is no
     * longer pending, so a repeated job never re-sends a delivered alert.
     *
     * @throws Throwable when the notifier fails, so the job is retried
     */
    public function deliver(int $alertId): void
    {
        $alert = $this->alerts->findAcrossTenants($alertId);

        if ($alert === null || $alert->status !== AlertStatus::Pending) {
            return;
        }

        $alert->increment('delivery_attempts');

        try {
            $this->notifier->send($alert);
        } catch (Throwable $exception) {
            $alert->update(['last_error' => Str::limit($exception->getMessage(), 1000)]);

            throw $exception;
        }

        $alert->update([
            'status' => AlertStatus::Delivered,
            'delivered_at' => now(),
        ]);
    }

    /**
     * Record that every attempt failed. Called once retries are exhausted.
     */
    public function markFailed(int $alertId, ?Throwable $exception): void
    {
        $alert = $this->alerts->findAcrossTenants($alertId);

        if ($alert === null || $alert->status !== AlertStatus::Pending) {
            return;
        }

        $alert->update([
            'status' => AlertStatus::Failed,
            'failed_at' => now(),
            'last_error' => Str::limit($exception?->getMessage() ?? $alert->last_error ?? 'Unknown error.', 1000),
        ]);

        Log::error('Alert delivery failed', [
            'alert_id' => $alert->id,
            'tenant_id' => $alert->tenant_id,
            'device_id' => $alert->device_id,
            'type' => $alert->type->value,
            'attempts' => $alert->delivery_attempts,
            'error' => $alert->last_error,
        ]);
    }
}
