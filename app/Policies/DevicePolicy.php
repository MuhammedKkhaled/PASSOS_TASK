<?php

namespace App\Policies;

use App\Models\Device;
use App\Models\User;

/**
 * Defense in depth: the tenant scope already turns a foreign device into a
 * 404 during route binding; this policy re-checks ownership explicitly.
 */
class DevicePolicy
{
    public function view(User $user, Device $device): bool
    {
        return $user->isAdmin() && $device->tenant_id === $user->tenant_id;
    }
}
