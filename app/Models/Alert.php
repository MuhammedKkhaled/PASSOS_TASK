<?php

namespace App\Models;

use App\Enums\AlertStatus;
use App\Enums\AlertType;
use Carbon\CarbonImmutable;
use Database\Factories\AlertFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property string $tenant_id
 * @property string $device_id
 * @property AlertType $type
 * @property AlertStatus $status
 * @property string|null $threshold
 * @property string|null $trigger_reading_id
 * @property string $dedupe_key
 * @property CarbonImmutable|null $episode_started_at
 * @property CarbonImmutable|null $episode_ended_at
 * @property CarbonImmutable $triggered_at
 * @property string|null $peak_temperature
 * @property int $delivery_attempts
 * @property string|null $last_error
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $failed_at
 */
class Alert extends Model
{
    /** @use HasFactory<AlertFactory> */
    use BelongsToTenant, HasFactory;

    /**
     * Keep sub-second precision: episode bounds come from readings' recorded_at.
     *
     * @var string
     */
    protected $dateFormat = 'Y-m-d H:i:s.uP';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'device_id',
        'type',
        'status',
        'threshold',
        'trigger_reading_id',
        'dedupe_key',
        'episode_started_at',
        'episode_ended_at',
        'triggered_at',
        'peak_temperature',
        'delivery_attempts',
        'last_error',
        'delivered_at',
        'failed_at',
    ];

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => AlertType::class,
            'status' => AlertStatus::class,
            'threshold' => 'decimal:2',
            'peak_temperature' => 'decimal:2',
            'delivery_attempts' => 'integer',
            'episode_started_at' => 'immutable_datetime',
            'episode_ended_at' => 'immutable_datetime',
            'triggered_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Device, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
