<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class ShowDeviceStatusRequest extends FormRequest
{
    /**
     * Route binding already 404s a device of another tenant; DevicePolicy
     * re-checks that an admin of the device's company is asking.
     */
    public function authorize(): bool
    {
        $user = $this->user();
        $device = $this->route('device');

        return $user instanceof User && $device instanceof Device && $user->can('view', $device);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
