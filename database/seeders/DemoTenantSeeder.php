<?php

namespace Database\Seeders;

use App\Enums\TokenAbility;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Device;
use App\Models\User;
use App\Services\MqttDeviceCredentials;
use Illuminate\Database\Seeder;

/**
 * Two demo companies with different alert thresholds, two devices and one
 * admin each. Idempotent: re-running updates rows in place and rotates the
 * seeded tokens, which are printed to the console and never stored in git,
 * together with each device's MQTT password. The broker learns those
 * passwords from `php artisan mqtt:sync-credentials` (run by `make up`).
 */
class DemoTenantSeeder extends Seeder
{
    public const TOKEN_NAME = 'demo-seed';

    public const ADMIN_PASSWORD = 'password';

    /**
     * @var list<array{name: string, threshold: string, admin_email: string, devices: array<string, string>}>
     */
    private const COMPANIES = [
        [
            'name' => 'Polar Freight',
            'threshold' => '8.00',
            'admin_email' => 'admin@polar-freight.test',
            'devices' => ['PF-0001' => 'Polar Reefer 1', 'PF-0002' => 'Polar Reefer 2'],
        ],
        [
            'name' => 'Nordic Pharma',
            'threshold' => '5.00',
            'admin_email' => 'admin@nordic-pharma.test',
            'devices' => ['NP-0001' => 'Nordic Cold Box 1', 'NP-0002' => 'Nordic Cold Box 2'],
        ],
    ];

    public function run(MqttDeviceCredentials $mqttCredentials): void
    {
        $rows = [];

        foreach (self::COMPANIES as $definition) {
            $company = Company::query()->updateOrCreate(
                ['name' => $definition['name']],
                ['alert_threshold' => $definition['threshold']],
            );

            $company->run(function () use ($company, $definition, $mqttCredentials, &$rows): void {
                $admin = User::query()->updateOrCreate(
                    ['email' => $definition['admin_email']],
                    [
                        'name' => $definition['name'].' Admin',
                        'password' => self::ADMIN_PASSWORD,
                        'role' => UserRole::Admin,
                        'email_verified_at' => now(),
                    ],
                );

                $rows[] = [$company->name, 'admin', $admin->email, $this->rotateToken($admin, TokenAbility::forAdmin()), '-'];

                foreach ($definition['devices'] as $serial => $name) {
                    $device = Device::query()->updateOrCreate(
                        ['serial' => $serial],
                        ['name' => $name, 'is_active' => true],
                    );

                    $rows[] = [
                        $company->name,
                        'device',
                        $device->id,
                        $this->rotateToken($device, TokenAbility::forDevice()),
                        $mqttCredentials->passwordFor($device),
                    ];
                }
            });
        }

        $this->command->info('Demo tenants seeded. Admin password: '.self::ADMIN_PASSWORD);
        $this->command->info('MQTT username = device ID. Publish to devices/{device ID}/readings.');
        $this->command->table(['Company', 'Principal', 'Email / device ID', 'Bearer token', 'MQTT password'], $rows);
    }

    /**
     * Revoke the previous seeded token and issue a fresh one.
     *
     * @param  list<string>  $abilities
     */
    private function rotateToken(User|Device $principal, array $abilities): string
    {
        $principal->tokens()->where('name', self::TOKEN_NAME)->delete();

        return $principal->createToken(self::TOKEN_NAME, $abilities)->plainTextToken;
    }
}
