<?php

return [

    /*
    |--------------------------------------------------------------------------
    | MQTT Ingestion
    |--------------------------------------------------------------------------
    |
    | `topic` is what mqtt:subscribe subscribes to. To run several subscribers
    | side by side, use the shared subscription
    | `$share/ingestors/devices/+/readings` (and give each instance its own
    | MQTT_CLIENT_ID): the broker then delivers each message to only one of
    | them.
    |
    | `device_credentials_file` is written by mqtt:sync-credentials and read by
    | the broker (docker-compose mounts its folder into the mosquitto
    | container), which reloads it within a few seconds of a change.
    |
    */

    'mqtt' => [
        'topic' => env('MQTT_READINGS_TOPIC', 'devices/+/readings'),

        'device_credentials_file' => env('MQTT_DEVICE_CREDENTIALS_FILE', storage_path('app/mosquitto/devices.passwd')),

        'reconnect_max_delay_seconds' => (int) env('MQTT_RECONNECT_MAX_DELAY', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Batch Ingestion
    |--------------------------------------------------------------------------
    |
    | POST /api/v1/readings/batch is rate limited per device (the
    | `readings-batch` limiter in AppServiceProvider).
    |
    */

    'http' => [
        'batch_requests_per_minute' => (int) env('READINGS_BATCH_REQUESTS_PER_MINUTE', 60),
    ],

];
