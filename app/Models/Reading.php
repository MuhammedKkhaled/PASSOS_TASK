<?php

namespace App\Models;

use App\Enums\ReadingSource;
use Carbon\CarbonImmutable;
use Database\Factories\ReadingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * One temperature reading. Rows are append-only, so there is no updated_at.
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $device_id
 * @property string $reading_id
 * @property CarbonImmutable $recorded_at
 * @property CarbonImmutable $received_at
 * @property string $temperature
 * @property string|null $lat
 * @property string|null $lng
 * @property int|null $battery
 * @property ReadingSource $source
 */
class Reading extends Model
{
    /** @use HasFactory<ReadingFactory> */
    use BelongsToTenant, HasFactory;

    public const UPDATED_AT = null;

    /**
     * Keep sub-second precision: readings are ordered by recorded_at.
     *
     * @var string
     */
    protected $dateFormat = 'Y-m-d H:i:s.uP';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'device_id',
        'reading_id',
        'recorded_at',
        'received_at',
        'temperature',
        'lat',
        'lng',
        'battery',
        'source',
    ];

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'recorded_at' => 'immutable_datetime',
            'received_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'temperature' => 'decimal:2',
            'lat' => 'decimal:6',
            'lng' => 'decimal:6',
            'battery' => 'integer',
            'source' => ReadingSource::class,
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
