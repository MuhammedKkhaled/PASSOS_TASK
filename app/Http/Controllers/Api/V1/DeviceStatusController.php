<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\ApiController;
use App\Http\Requests\Api\V1\ShowDeviceStatusRequest;
use App\Http\Resources\DeviceStatusResource;
use App\Models\Device;
use App\Services\DeviceStatusService;
use Illuminate\Http\JsonResponse;

class DeviceStatusController extends ApiController
{
    public function __construct(private readonly DeviceStatusService $statuses) {}

    public function __invoke(ShowDeviceStatusRequest $request, Device $device): JsonResponse
    {
        return $this->success(new DeviceStatusResource($this->statuses->statusFor($device)), 'Device status retrieved.');
    }
}
