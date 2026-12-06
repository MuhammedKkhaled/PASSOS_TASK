<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Device Status
    |--------------------------------------------------------------------------
    |
    | A device is offline once nothing was received from it for
    | `offline_after_minutes`; devices:detect-silent raises one
    | `device_silent` alert per such silence. Devices that never reported
    | are offline but never "silent".
    |
    | The silent flag expires after `silent_flag_ttl_days` so flags of
    | removed devices do not pile up; the alerts' unique dedupe key still
    | prevents a second alert for the same silence.
    |
    */

    'offline_after_minutes' => 15,

    'silent_flag_ttl_days' => 7,

    'silent_scan_limit' => 1000,

];
