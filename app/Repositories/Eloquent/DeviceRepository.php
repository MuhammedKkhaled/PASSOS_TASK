<?php

namespace App\Repositories\Eloquent;

use App\Models\Device;
use App\Repositories\Contracts\DeviceRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Stancl\Tenancy\Database\TenantScope;

class DeviceRepository implements DeviceRepositoryInterface
{
    public function findAcrossTenants(string $id): ?Device
    {
        return Device::query()->withoutGlobalScope(TenantScope::class)->with('tenant')->find($id);
    }

    /**
     * @return Collection<int, Device>
     */
    public function activeAcrossTenants(): Collection
    {
        return Device::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('is_active', true)
            ->orderBy('serial')
            ->get();
    }
}
