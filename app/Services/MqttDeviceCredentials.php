<?php

namespace App\Services;

use App\Models\Device;
use App\Repositories\Contracts\DeviceRepositoryInterface;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Broker credentials for devices: the MQTT username is the device ID (the
 * broker ACL lets each user publish only to devices/{username}/readings)
 * and the password is derived from the device ID and the app key.
 *
 * Derived passwords need no storage and let the sample publisher connect as
 * any device. Rotating APP_KEY rotates every device password. Production
 * would use per-device secrets or mTLS with a dynamic auth plugin instead.
 */
class MqttDeviceCredentials
{
    /**
     * PBKDF2 rounds, matching mosquitto_passwd 2.1's default.
     */
    public const int HASH_ITERATIONS = 20000;

    public function __construct(private readonly DeviceRepositoryInterface $devices) {}

    public function usernameFor(Device $device): string
    {
        return $device->id;
    }

    public function passwordFor(Device $device): string
    {
        $key = config('app.key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('APP_KEY must be set to derive MQTT device passwords.');
        }

        return hash_hmac('sha256', 'mqtt-device:'.$device->id, $key);
    }

    /**
     * One line of a Mosquitto password file, in its PBKDF2-SHA512 (`$7$`)
     * format: `username:$7$iterations$base64(salt)$base64(hash)`.
     */
    public function passwordFileEntry(string $username, string $password): string
    {
        $salt = random_bytes(64);
        $hash = hash_pbkdf2('sha512', $password, $salt, self::HASH_ITERATIONS, 64, true);

        return sprintf('%s:$7$%d$%s$%s', $username, self::HASH_ITERATIONS, base64_encode($salt), base64_encode($hash));
    }

    /**
     * Write a password file with every active device, replacing the file in
     * one rename so the broker never reads it half-written.
     *
     * @return int the number of devices written
     */
    public function writePasswordFile(string $path): int
    {
        $devices = $this->devices->activeAcrossTenants();
        $lines = $devices->map(fn (Device $device): string => $this->passwordFileEntry(
            $this->usernameFor($device),
            $this->passwordFor($device),
        ));

        File::ensureDirectoryExists(dirname($path));

        $temporaryPath = $path.'.tmp';
        File::put($temporaryPath, $lines->implode(PHP_EOL).($lines->isEmpty() ? '' : PHP_EOL));
        File::chmod($temporaryPath, 0644);
        File::move($temporaryPath, $path);

        return $devices->count();
    }
}
