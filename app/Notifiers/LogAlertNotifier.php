<?php

namespace App\Notifiers;

use App\Contracts\Notifiers\AlertNotifier;
use App\Models\Alert;
use Illuminate\Support\Facades\Log;

/**
 * Default notifier: one structured log line per alert.
 */
class LogAlertNotifier implements AlertNotifier
{
    public function send(Alert $alert): void
    {
        Log::info('Alert notification sent', [
            'alert_id' => $alert->id,
            'tenant_id' => $alert->tenant_id,
            'device_id' => $alert->device_id,
            'type' => $alert->type->value,
            'triggered_at' => $alert->triggered_at->toIso8601String(),
            'threshold' => $alert->threshold,
            'peak_temperature' => $alert->peak_temperature,
            'attempt' => $alert->delivery_attempts,
        ]);
    }
}
