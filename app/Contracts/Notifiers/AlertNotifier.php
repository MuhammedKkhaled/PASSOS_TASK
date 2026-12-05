<?php

namespace App\Contracts\Notifiers;

use App\Models\Alert;

/**
 * Sends one alert to the outside world (log, email, SMS, webhook…).
 * Delivery is at-least-once, so implementations should tolerate a repeat.
 */
interface AlertNotifier
{
    /**
     * @throws \Throwable when the alert could not be delivered; the job retries
     */
    public function send(Alert $alert): void;
}
