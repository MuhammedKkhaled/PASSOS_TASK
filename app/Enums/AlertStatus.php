<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

/**
 * Delivery state of an alert. Stored in alerts.status.
 */
enum AlertStatus: string
{
    use EnumValues;

    case Pending = 'pending';
    case Delivered = 'delivered';
    case Failed = 'failed';
}
