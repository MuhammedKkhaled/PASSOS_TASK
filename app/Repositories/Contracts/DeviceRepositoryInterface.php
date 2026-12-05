<?php

namespace App\Repositories\Contracts;

use App\Models\Device;
use Illuminate\Database\Eloquent\Collection;

/**
 * Device lookups for paths with no tenant context yet (MQTT ingestion and
 * broker credentials), so they ignore the tenant scope on purpose.
 */
interface DeviceRepositoryInterface
{
    /**
     * Find a device by ID in any tenant, with its tenant loaded (callers
     * need it to initialize tenancy).
     */
    public function findAcrossTenants(string $id): ?Device;

    /**
     * Find a device in any tenant and lock its row until the transaction
     * ends, with its tenant loaded. Serializes alert evaluation per device.
     */
    public function lockForAlertEvaluation(string $id): ?Device;

    /**
     * Every active device in every tenant, ordered by serial.
     *
     * @return Collection<int, Device>
     */
    public function activeAcrossTenants(): Collection;
}
