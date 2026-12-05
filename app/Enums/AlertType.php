<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

/**
 * Kind of condition that raised an alert. Stored in alerts.type.
 */
enum AlertType: string
{
    use EnumValues;

    case TemperatureHigh = 'temperature_high';
    case DeviceSilent = 'device_silent';
}
