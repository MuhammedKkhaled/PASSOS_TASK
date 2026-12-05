<?php

namespace App\Notifiers;

use App\Contracts\Notifiers\AlertNotifier;
use App\Models\Alert;
use RuntimeException;

/**
 * For tests and demos: fails the first N delivery attempts of every alert,
 * then succeeds. It counts with the alert's delivery_attempts column, so it
 * behaves the same across workers and processes.
 */
class FakeFailingAlertNotifier implements AlertNotifier
{
    public function __construct(private readonly int $failures) {}

    public function send(Alert $alert): void
    {
        if ($alert->delivery_attempts <= $this->failures) {
            throw new RuntimeException("Simulated notifier failure (attempt {$alert->delivery_attempts} of {$this->failures} failing).");
        }
    }
}
