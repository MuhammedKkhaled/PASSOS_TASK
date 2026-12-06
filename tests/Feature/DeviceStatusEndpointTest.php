<?php

use App\Enums\ReadingSource;
use App\Enums\TokenAbility;
use App\Models\Company;
use App\Models\Device;
use App\Models\Reading;
use App\Models\User;
use App\Repositories\Contracts\DeviceStateRepositoryInterface;
use App\Services\ReadingIngestionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-05T12:00:00Z'));

    $this->company = Company::factory()->create();
    $this->device = Device::factory()->for($this->company, 'tenant')->create();
    $this->admin = User::factory()->for($this->company, 'tenant')->create();
    $this->token = $this->admin->createToken('test', TokenAbility::forAdmin())->plainTextToken;
});

function getStatus(string $token, string $deviceId): TestResponse
{
    app('auth')->forgetGuards();

    return test()->withToken($token)->getJson(route('api.v1.devices.status', ['device' => $deviceId]));
}

it('reports a device that just sent a reading as online with that reading', function (): void {
    $payload = readingPayload($this->device->id, ['recorded_at' => '2026-12-05T11:59:30.125Z', 'temperature' => 4.5, 'lat' => 30.04442, 'lng' => 31.235712, 'battery' => 87]);
    app(ReadingIngestionService::class)->ingest($this->device, [$payload], ReadingSource::Mqtt);

    getStatus($this->token, $this->device->id)
        ->assertOk()
        ->assertExactJson([
            'success' => true,
            'message' => 'Device status retrieved.',
            'data' => [
                'device_id' => $this->device->id,
                'status' => 'online',
                'last_seen_at' => '2026-12-05T12:00:00.000000Z',
                'last_reading' => [
                    'reading_id' => $payload['reading_id'],
                    'recorded_at' => '2026-12-05T11:59:30.125000Z',
                    'temperature' => '4.50',
                    'lat' => '30.044420',
                    'lng' => '31.235712',
                    'battery' => 87,
                ],
            ],
            'meta' => null,
            'errors' => null,
        ]);
});

it('goes offline once nothing was received for more than 15 minutes', function (): void {
    app(ReadingIngestionService::class)->ingest($this->device, [readingPayload($this->device->id)], ReadingSource::Mqtt);

    $this->travel(15)->minutes();
    getStatus($this->token, $this->device->id)->assertJsonPath('data.status', 'online');

    $this->travel(1)->second();
    getStatus($this->token, $this->device->id)
        ->assertJsonPath('data.status', 'offline')
        ->assertJsonPath('data.last_seen_at', '2026-12-05T12:00:00.000000Z');
});

it('reports a backlog by receive time but keeps the newest reading by recorded_at', function (): void {
    $newest = readingPayload($this->device->id, ['recorded_at' => '2026-12-05T09:00:00Z']);
    $older = readingPayload($this->device->id, ['recorded_at' => '2026-12-05T08:00:00Z']);

    app(ReadingIngestionService::class)->ingest($this->device, [$newest, $older], ReadingSource::Http);

    getStatus($this->token, $this->device->id)
        ->assertJsonPath('data.status', 'online')
        ->assertJsonPath('data.last_reading.reading_id', $newest['reading_id']);
});

it('reports a device that never sent a reading as offline', function (): void {
    getStatus($this->token, $this->device->id)
        ->assertOk()
        ->assertJsonPath('data', [
            'device_id' => $this->device->id,
            'status' => 'offline',
            'last_seen_at' => null,
            'last_reading' => null,
        ]);
});

it('rebuilds a cold cache from the database and writes it back', function (): void {
    Reading::factory()->for($this->device)->create(['recorded_at' => '2026-12-05T11:40:00Z', 'received_at' => '2026-12-05T11:55:00Z']);
    $latest = Reading::factory()->for($this->device)->create(['recorded_at' => '2026-12-05T11:50:00Z', 'received_at' => '2026-12-05T11:51:00Z']);

    getStatus($this->token, $this->device->id)
        ->assertOk()
        ->assertJsonPath('data.status', 'online')
        ->assertJsonPath('data.last_seen_at', '2026-12-05T11:55:00.000000Z')
        ->assertJsonPath('data.last_reading.reading_id', $latest->reading_id);

    expect(app(DeviceStateRepositoryInterface::class)->find($this->device->id)?->lastReadingId)->toBe($latest->reading_id);
});

it('hides the devices of other companies', function (): void {
    getStatus($this->token, Device::factory()->create()->id)->assertNotFound();
});

it('returns 404 for a malformed device ID', function (): void {
    getStatus($this->token, 'not-a-uuid')->assertNotFound();
});

it('refuses device tokens and tokens without devices:read', function (array $abilities, bool $asDevice): void {
    $principal = $asDevice ? $this->device : $this->admin;
    $token = $principal->createToken('test', $abilities)->plainTextToken;

    getStatus($token, $this->device->id)->assertForbidden();
})->with([
    'device token' => [TokenAbility::forDevice(), true],
    'admin token with alerts:read only' => [[TokenAbility::AlertsRead->value], false],
]);

it('requires authentication', function (): void {
    $this->getJson(route('api.v1.devices.status', ['device' => $this->device->id]))->assertUnauthorized();
});
