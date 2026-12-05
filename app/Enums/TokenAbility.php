<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

/**
 * Sanctum token abilities. Devices write readings; admins read alerts and devices.
 */
enum TokenAbility: string
{
    use EnumValues;

    case ReadingsWrite = 'readings:write';
    case AlertsRead = 'alerts:read';
    case DevicesRead = 'devices:read';

    /**
     * @return list<string>
     */
    public static function forDevice(): array
    {
        return [self::ReadingsWrite->value];
    }

    /**
     * @return list<string>
     */
    public static function forAdmin(): array
    {
        return [self::AlertsRead->value, self::DevicesRead->value];
    }
}
