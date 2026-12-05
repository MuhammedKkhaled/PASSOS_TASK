<?php

namespace App\Enums\Concerns;

/**
 * Helpers for backed enums, used by validation rules and seeders.
 *
 * @mixin \BackedEnum
 */
trait EnumValues
{
    /**
     * The backing value of every case, in declaration order.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
