<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

/**
 * Computed device connectivity. Derived from last-seen time, never stored.
 */
enum DeviceConnectivity: string
{
    use EnumValues;

    case Online = 'online';
    case Offline = 'offline';
}
