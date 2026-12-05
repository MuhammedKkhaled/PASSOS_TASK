<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

/**
 * Pagination strategy reported in the response envelope's meta.pagination.type.
 */
enum PaginationType: string
{
    use EnumValues;

    case Cursor = 'cursor';
    case Offset = 'offset';
}
