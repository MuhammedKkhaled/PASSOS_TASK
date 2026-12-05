<?php

namespace App\Models;

use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Models\Tenant;

/**
 * A tenant. Stored in the `tenants` table; attributes not listed in
 * getCustomColumns() go into the `data` JSON column.
 *
 * @property string $id
 * @property string $name
 * @property string $alert_threshold
 */
class Company extends Tenant
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    /**
     * Columns that are real table columns rather than keys in `data`.
     *
     * @return list<string>
     */
    public static function getCustomColumns(): array
    {
        return ['id', 'name', 'alert_threshold', 'created_at', 'updated_at'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'alert_threshold' => 'decimal:2',
        ];
    }

    /**
     * @return HasMany<Device, $this>
     */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class, 'tenant_id');
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'tenant_id');
    }
}
