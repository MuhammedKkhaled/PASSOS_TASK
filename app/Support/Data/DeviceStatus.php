<?php

namespace App\Support\Data;

use App\Enums\DeviceConnectivity;

/**
 * What GET /devices/{device}/status reports. `state` is null for a device
 * that never reported.
 */
final readonly class DeviceStatus
{
    public function __construct(
        public string $deviceId,
        public DeviceConnectivity $connectivity,
        public ?DeviceState $state,
    ) {}
}
