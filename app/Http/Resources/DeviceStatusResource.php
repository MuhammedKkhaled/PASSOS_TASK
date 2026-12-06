<?php

namespace App\Http\Resources;

use App\Support\Data\DeviceStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `last_seen_at` is when the server last received a reading (a device
 * uploading an old backlog is online now); `last_reading` is the newest
 * reading by recorded_at. Both are null for a device that never reported.
 *
 * @property DeviceStatus $resource
 */
class DeviceStatusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $state = $this->resource->state;

        return [
            'device_id' => $this->resource->deviceId,
            'status' => $this->resource->connectivity->value,
            'last_seen_at' => $state?->lastSeenAt->toJSON(),
            'last_reading' => $state === null ? null : [
                'reading_id' => $state->lastReadingId,
                'recorded_at' => $state->lastRecordedAt->toJSON(),
                'temperature' => $state->temperature,
                'lat' => $state->lat,
                'lng' => $state->lng,
                'battery' => $state->battery,
            ],
        ];
    }
}
