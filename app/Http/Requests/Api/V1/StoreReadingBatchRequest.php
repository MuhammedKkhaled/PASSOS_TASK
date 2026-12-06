<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Device;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * Validates the batch envelope only. Each reading is validated on its own
 * by ReadingValidator during ingestion, because one bad reading must not
 * reject the other 499.
 */
class StoreReadingBatchRequest extends FormRequest
{
    public const int MAX_READINGS = 500;

    /**
     * Only an active device may submit readings. The `readings:write`
     * ability middleware already keeps admin tokens out.
     */
    public function authorize(): Response
    {
        $principal = $this->user('sanctum');

        if (! $principal instanceof Device) {
            return Response::deny('Only devices can submit readings.');
        }

        return $principal->is_active
            ? Response::allow()
            : Response::deny('This device is inactive.');
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'readings' => ['required', 'list', 'min:1', 'max:'.self::MAX_READINGS],
        ];
    }

    /**
     * The authenticated device the readings belong to.
     */
    public function device(): Device
    {
        $principal = $this->user('sanctum');

        if (! $principal instanceof Device) {
            throw new LogicException('device() is only available after authorization.');
        }

        return $principal;
    }
}
