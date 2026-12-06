<?php

namespace App\Repositories\Eloquent;

use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Models\Alert;
use App\Models\Device;
use App\Repositories\Contracts\AlertRepositoryInterface;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Database\Eloquent\Builder;
use Stancl\Tenancy\Database\TenantScope;

class AlertRepository implements AlertRepositoryInterface
{
    public function findAcrossTenants(int $id): ?Alert
    {
        return Alert::query()->withoutGlobalScope(TenantScope::class)->find($id);
    }

    public function findOverlappingTemperatureEpisode(Device $device, CarbonInterface $start, CarbonInterface $end): ?Alert
    {
        return Alert::query()
            ->where('device_id', $device->id)
            ->where('type', AlertType::TemperatureHigh)
            ->where('episode_started_at', '<=', $this->bind($end))
            ->where('episode_ended_at', '>=', $this->bind($start))
            ->orderBy('id')
            ->first();
    }

    public function latestTemperatureTriggerWithin(Device $device, CarbonInterface $moment, int $minutes): ?CarbonImmutable
    {
        return Alert::query()
            ->where('device_id', $device->id)
            ->where('type', AlertType::TemperatureHigh)
            ->where('triggered_at', '>', $this->bind($moment->toImmutable()->subMinutes($minutes)))
            ->where('triggered_at', '<', $this->bind($moment->toImmutable()->addMinutes($minutes)))
            ->orderByDesc('triggered_at')
            ->first()
            ?->triggered_at;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createForDevice(Device $device, array $attributes): Alert
    {
        $alert = new Alert(['device_id' => $device->id, ...$attributes]);
        $alert->tenant_id = $device->tenant_id;
        $alert->save();

        return $alert;
    }

    /**
     * @return CursorPaginator<int, Alert>
     */
    public function cursorForDevice(Device $device, int $perPage, ?AlertStatus $status = null, ?AlertType $type = null): CursorPaginator
    {
        return Alert::query()
            ->where('device_id', $device->id)
            ->when($status, fn (Builder $query, AlertStatus $status) => $query->where('status', $status))
            ->when($type, fn (Builder $query, AlertType $type) => $query->where('type', $type))
            ->orderByDesc('id')
            ->cursorPaginate($perPage);
    }

    /**
     * @return list<int>
     */
    public function stalePendingIds(CarbonInterface $createdBefore, int $limit): array
    {
        return Alert::query()
            ->withoutGlobalScope(TenantScope::class)
            ->where('status', AlertStatus::Pending)
            ->where('created_at', '<', $this->bind($createdBefore))
            ->orderBy('created_at')
            ->limit($limit)
            ->pluck('id')
            ->all();
    }

    /**
     * Format a moment with microseconds and UTC offset; Laravel's default
     * date binding format drops both.
     */
    private function bind(CarbonInterface $moment): string
    {
        return $moment->format((new Alert)->getDateFormat());
    }
}
