<?php

use App\Enums\AlertStatus;
use App\Enums\TokenAbility;
use App\Models\Alert;
use App\Models\Company;
use App\Models\Device;
use App\Models\User;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->company = Company::factory()->create();
    $this->device = Device::factory()->for($this->company, 'tenant')->create();
    $this->admin = User::factory()->for($this->company, 'tenant')->create();
    $this->token = $this->admin->createToken('test', TokenAbility::forAdmin())->plainTextToken;
});

/**
 * GET a device's alerts with the given bearer token and query.
 *
 * @param  array<string, mixed>  $query
 */
function getAlerts(string $token, string $deviceId, array $query = []): TestResponse
{
    app('auth')->forgetGuards();

    return test()->withToken($token)->getJson(route('api.v1.devices.alerts.index', ['device' => $deviceId, ...$query]));
}

it('lists the device alerts newest first in the envelope', function (): void {
    $alerts = Alert::factory()->count(3)->for($this->device)->create();
    Alert::factory()->for(Device::factory()->for($this->company, 'tenant'))->create();

    $response = getAlerts($this->token, $this->device->id)
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Alerts retrieved.')
        ->assertJsonPath('errors', null)
        ->assertJsonPath('meta.pagination', [
            'type' => 'cursor',
            'per_page' => 20,
            'next_cursor' => null,
            'prev_cursor' => null,
            'has_more' => false,
        ]);

    expect($response->json('data.*.id'))->toBe($alerts->pluck('id')->reverse()->values()->all());
});

it('returns each alert with its episode and delivery details', function (): void {
    $alert = Alert::factory()->for($this->device)->failed()->create();

    getAlerts($this->token, $this->device->id)
        ->assertOk()
        ->assertJsonPath('data.0', [
            'id' => $alert->id,
            'device_id' => $this->device->id,
            'type' => 'temperature_high',
            'status' => 'failed',
            'threshold' => '8.00',
            'peak_temperature' => $alert->peak_temperature,
            'trigger_reading_id' => $alert->trigger_reading_id,
            'triggered_at' => $alert->triggered_at->toJSON(),
            'episode_started_at' => $alert->episode_started_at->toJSON(),
            'episode_ended_at' => $alert->episode_ended_at->toJSON(),
            'delivery' => [
                'attempts' => 3,
                'last_error' => 'Notifier unavailable.',
                'delivered_at' => null,
                'failed_at' => $alert->failed_at->toJSON(),
            ],
            'created_at' => $alert->created_at->toJSON(),
        ]);
});

it('keeps pages stable while new alerts arrive between requests', function (): void {
    $original = Alert::factory()->count(5)->for($this->device)->create()->pluck('id')->reverse()->values();

    $first = getAlerts($this->token, $this->device->id, ['per_page' => 2])->assertOk();
    Alert::factory()->count(2)->for($this->device)->create();
    $second = getAlerts($this->token, $this->device->id, ['per_page' => 2, 'cursor' => $first->json('meta.pagination.next_cursor')])->assertOk();
    Alert::factory()->for($this->device)->create();
    $third = getAlerts($this->token, $this->device->id, ['per_page' => 2, 'cursor' => $second->json('meta.pagination.next_cursor')])->assertOk();

    expect($first->json('data.*.id'))->toBe($original->slice(0, 2)->values()->all())
        ->and($first->json('meta.pagination.has_more'))->toBeTrue()
        ->and($second->json('data.*.id'))->toBe($original->slice(2, 2)->values()->all())
        ->and($second->json('meta.pagination.prev_cursor'))->not->toBeNull()
        ->and($third->json('data.*.id'))->toBe($original->slice(4)->values()->all())
        ->and($third->json('meta.pagination.has_more'))->toBeFalse()
        ->and($third->json('meta.pagination.next_cursor'))->toBeNull();
});

it('filters by status and type', function (): void {
    $pending = Alert::factory()->for($this->device)->create();
    $delivered = Alert::factory()->for($this->device)->delivered()->create();
    $silent = Alert::factory()->for($this->device)->silent()->create();

    expect(getAlerts($this->token, $this->device->id, ['status' => 'delivered'])->json('data.*.id'))->toBe([$delivered->id])
        ->and(getAlerts($this->token, $this->device->id, ['type' => 'device_silent'])->json('data.*.id'))->toBe([$silent->id])
        ->and(getAlerts($this->token, $this->device->id, ['type' => 'temperature_high', 'status' => AlertStatus::Pending->value])->json('data.*.id'))->toBe([$pending->id]);
});

it('rejects invalid query parameters', function (array $query, string $field): void {
    getAlerts($this->token, $this->device->id, $query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors([$field])
        ->assertJsonPath('data', null);
})->with([
    'per_page zero' => [['per_page' => 0], 'per_page'],
    'per_page above 100' => [['per_page' => 101], 'per_page'],
    'per_page not a number' => [['per_page' => 'many'], 'per_page'],
    'unknown status' => [['status' => 'snoozed'], 'status'],
    'unknown type' => [['type' => 'door_open'], 'type'],
]);

it('accepts 100 per page', function (): void {
    getAlerts($this->token, $this->device->id, ['per_page' => 100])
        ->assertOk()
        ->assertJsonPath('meta.pagination.per_page', 100);
});

it('hides the devices of other companies', function (): void {
    $foreignDevice = Device::factory()->create();
    Alert::factory()->for($foreignDevice)->create();

    getAlerts($this->token, $foreignDevice->id)
        ->assertNotFound()
        ->assertJsonPath('message', 'Resource not found.');
});

it('returns 404 for an unknown or malformed device ID', function (string $deviceId): void {
    getAlerts($this->token, $deviceId)->assertNotFound()->assertJsonPath('success', false);
})->with(['unknown' => ['0193a0b5-5d55-7a4f-9a3b-1f2e3d4c5b6a'], 'malformed' => ['not-a-uuid']]);

it('requires authentication', function (): void {
    $this->getJson(route('api.v1.devices.alerts.index', ['device' => $this->device->id]))
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Unauthenticated.');
});

it('refuses device tokens', function (): void {
    $deviceToken = $this->device->createToken('test', TokenAbility::forDevice())->plainTextToken;

    getAlerts($deviceToken, $this->device->id)->assertForbidden()->assertJsonPath('success', false);
});

it('refuses an admin token without the alerts:read ability', function (): void {
    $token = $this->admin->createToken('test', [TokenAbility::DevicesRead->value])->plainTextToken;

    getAlerts($token, $this->device->id)->assertForbidden();
});
