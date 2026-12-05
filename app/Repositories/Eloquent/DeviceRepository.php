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
     * `FOR NO KEY UPDATE` conflicts with itself, so evaluations of one
     * device run one at a time, but not with the `FOR KEY SHARE` lock that
     * inserting a reading takes on the device through its foreign key, so
     * ingestion is never blocked by an evaluation.
     */
    public function lockForAlertEvaluation(string $id): ?Device
    {
        return Device::query()
            ->withoutGlobalScope(TenantScope::class)
            ->with('tenant')
            ->lock('for no key update')
            ->find($id);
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
