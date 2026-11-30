<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dashboard Allow-List
    |--------------------------------------------------------------------------
    |
    | Outside the local environment, the Horizon and Telescope dashboards are
    | only reachable by authenticated users whose email is in this list.
    | Provide a comma-separated list in MONITORING_DASHBOARD_EMAILS.
    |
    */

    'dashboard_emails' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('MONITORING_DASHBOARD_EMAILS', '')),
    ))),

];
