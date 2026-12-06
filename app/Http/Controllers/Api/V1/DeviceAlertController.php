<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\V1\ListDeviceAlertsRequest;
use App\Http\Resources\AlertResource;
use App\Models\Device;
use App\Repositories\Contracts\AlertRepositoryInterface;
use Illuminate\Http\JsonResponse;

class DeviceAlertController extends ApiController
{
    public function __construct(private readonly AlertRepositoryInterface $alerts) {}

    /**
     * A device's alerts, newest first, with cursor pagination: new alerts
     * arriving between page requests never shift or repeat rows.
     */
    public function index(ListDeviceAlertsRequest $request, Device $device): JsonResponse
    {
        $alerts = $this->alerts->cursorForDevice($device, $request->perPage(), $request->status(), $request->type());

        return $this->paginated(AlertResource::collection($alerts), 'Alerts retrieved.');
    }
}
