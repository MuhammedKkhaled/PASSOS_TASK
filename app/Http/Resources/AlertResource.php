<?php

namespace App\Http\Resources;

use App\Models\Alert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Timestamps are ISO 8601 in UTC with microseconds, the precision readings
 * are ordered by.
 *
 * @mixin Alert
 */
class AlertResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'device_id' => $this->device_id,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'threshold' => $this->threshold,
            'peak_temperature' => $this->peak_temperature,
            'trigger_reading_id' => $this->trigger_reading_id,
            'triggered_at' => $this->triggered_at->toJSON(),
            'episode_started_at' => $this->episode_started_at?->toJSON(),
            'episode_ended_at' => $this->episode_ended_at?->toJSON(),
            'delivery' => [
                'attempts' => $this->delivery_attempts,
                'last_error' => $this->last_error,
                'delivered_at' => $this->delivered_at?->toJSON(),
                'failed_at' => $this->failed_at?->toJSON(),
            ],
            'created_at' => $this->created_at?->toJSON(),
        ];
    }
}
