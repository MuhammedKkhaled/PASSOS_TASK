<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Models\Device;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListDeviceAlertsRequest extends FormRequest
{
    public const int DEFAULT_PER_PAGE = 20;

    public const int MAX_PER_PAGE = 100;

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
        return [
            'per_page' => ['sometimes', 'integer', 'between:1,'.self::MAX_PER_PAGE],
            'cursor' => ['sometimes', 'string', 'max:512'],
            'status' => ['sometimes', Rule::enum(AlertStatus::class)],
            'type' => ['sometimes', Rule::enum(AlertType::class)],
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? self::DEFAULT_PER_PAGE);
    }

    public function status(): ?AlertStatus
    {
        return $this->enum('status', AlertStatus::class);
    }

    public function type(): ?AlertType
    {
        return $this->enum('type', AlertType::class);
    }
}
