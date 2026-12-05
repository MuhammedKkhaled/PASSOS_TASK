<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

/**
 * Role of a tenant user. Stored in users.role.
 */
enum UserRole: string
{
    use EnumValues;

    case Admin = 'admin';
}
