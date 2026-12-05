<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

/**
 * Channel a reading arrived through. Stored in readings.source.
 */
enum ReadingSource: string
{
    use EnumValues;

    case Mqtt = 'mqtt';
    case Http = 'http';
}
