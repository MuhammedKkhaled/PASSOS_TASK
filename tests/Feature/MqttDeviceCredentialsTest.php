<?php

use App\Models\Device;
use App\Services\MqttDeviceCredentials;
use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->credentials = app(MqttDeviceCredentials::class);
    $this->path = storage_path('framework/testing/mosquitto-'.uniqid().'/devices.passwd');
    config(['ingestion.mqtt.device_credentials_file' => $this->path]);
});

afterEach(function (): void {
    File::deleteDirectory(dirname($this->path));
});

/**
 * Check a Mosquitto `$7$` entry the way the broker does.
 */
function mosquittoPasswordMatches(string $entry, string $password): bool
{
    [, , $iterations, $salt, $hash] = explode('$', explode(':', $entry, 2)[1]);

    return hash_equals(base64_decode($hash), hash_pbkdf2('sha512', $password, base64_decode($salt), (int) $iterations, 64, true));
}

it('uses the device ID as username and derives a stable password per device', function (): void {
    [$first, $second] = Device::factory()->count(2)->create();

    expect($this->credentials->usernameFor($first))->toBe($first->id)
        ->and($this->credentials->passwordFor($first))->toBe($this->credentials->passwordFor($first->fresh()))
        ->and($this->credentials->passwordFor($first))->not->toBe($this->credentials->passwordFor($second));
});

it('derives different passwords under a different app key', function (): void {
    $device = Device::factory()->create();
    $before = $this->credentials->passwordFor($device);

    config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

    expect($this->credentials->passwordFor($device))->not->toBe($before);
});

it('writes password file entries in the Mosquitto PBKDF2 format', function (): void {
    $entry = $this->credentials->passwordFileEntry('device-1', 's3cret');

    expect($entry)->toStartWith('device-1:$7$'.MqttDeviceCredentials::HASH_ITERATIONS.'$')
        ->and(mosquittoPasswordMatches($entry, 's3cret'))->toBeTrue()
        ->and(mosquittoPasswordMatches($entry, 'wrong'))->toBeFalse();
});

it('syncs a password file with every active device and no inactive one', function (): void {
    $active = Device::factory()->count(2)->create();
    $inactive = Device::factory()->create(['is_active' => false]);

    $this->artisan('mqtt:sync-credentials')->assertSuccessful();

    $entries = collect(file($this->path, FILE_IGNORE_NEW_LINES))
        ->keyBy(fn (string $entry): string => explode(':', $entry, 2)[0]);

    expect($entries->keys()->sort()->values()->all())->toBe($active->pluck('id')->sort()->values()->all())
        ->and($entries->has($inactive->id))->toBeFalse()
        ->and(mosquittoPasswordMatches($entries[$active[0]->id], $this->credentials->passwordFor($active[0])))->toBeTrue();
});
