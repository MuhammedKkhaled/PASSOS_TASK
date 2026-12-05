<?php

use App\Enums\TokenAbility;
use App\Models\Company;
use App\Models\Device;
use App\Models\User;
use Database\Seeders\DemoTenantSeeder;
use Laravel\Sanctum\PersonalAccessToken;

it('seeds two companies with their own thresholds, devices and admin', function (): void {
    $this->seed(DemoTenantSeeder::class);

    expect(Company::query()->orderBy('name')->pluck('alert_threshold', 'name')->all())
        ->toBe(['Nordic Pharma' => '5.00', 'Polar Freight' => '8.00']);

    Company::all()->each(function (Company $company): void {
        expect($company->devices()->count())->toBe(2)
            ->and($company->users()->count())->toBe(1);
    });
});

it('issues device and admin tokens with the right abilities', function (): void {
    $this->seed(DemoTenantSeeder::class);

    $device = Device::query()->firstOrFail();
    $admin = User::query()->firstOrFail();

    expect($device->tokens()->sole()->abilities)->toBe(TokenAbility::forDevice())
        ->and($admin->tokens()->sole()->abilities)->toBe(TokenAbility::forAdmin());
});

it('is idempotent and rotates seeded tokens instead of piling them up', function (): void {
    $this->seed(DemoTenantSeeder::class);
    $firstTokenIds = PersonalAccessToken::query()->pluck('id');

    $this->seed(DemoTenantSeeder::class);

    expect(Company::count())->toBe(2)
        ->and(Device::count())->toBe(4)
        ->and(User::count())->toBe(2)
        ->and(PersonalAccessToken::count())->toBe(6)
        ->and(PersonalAccessToken::query()->whereIn('id', $firstTokenIds)->exists())->toBeFalse();
});
