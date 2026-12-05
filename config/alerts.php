<?php

use App\Notifiers\FakeFailingAlertNotifier;
use App\Notifiers\LogAlertNotifier;

return [

    /*
    |--------------------------------------------------------------------------
    | Temperature Rule
    |--------------------------------------------------------------------------
    |
    | An alert is raised once `consecutive_readings` readings in a row (by
    | recorded_at) are above the company's alert_threshold. One episode (a
    | run of above-threshold readings) raises at most one alert, and no two
    | temperature alerts of a device trigger less than `cooldown_minutes`
    | apart on the recorded_at timeline.
    |
    */

    'consecutive_readings' => 3,

    'cooldown_minutes' => 10,

    /*
    |--------------------------------------------------------------------------
    | Delivery
    |--------------------------------------------------------------------------
    |
    | `notifier` picks the AlertNotifier implementation. `fake_failing` fails
    | the first `fake_failures` attempts of each alert, to exercise retries.
    | alerts:redispatch-stale re-queues alerts still pending after
    | `stale_after_minutes`.
    |
    */

    'notifier' => env('ALERT_NOTIFIER', 'log'),

    'notifiers' => [
        'log' => LogAlertNotifier::class,
        'fake_failing' => FakeFailingAlertNotifier::class,
    ],

    'fake_failures' => (int) env('ALERT_NOTIFIER_FAKE_FAILURES', 2),

    'stale_after_minutes' => 5,

];
