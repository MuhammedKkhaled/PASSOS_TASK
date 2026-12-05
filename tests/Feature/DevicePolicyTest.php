<?php

use App\Models\Company;
use App\Models\Device;
use App\Models\User;

it('lets an admin view a device of their own company', function (): void {
    $company = Company::factory()->create();
    $admin = User::factory()->for($company, 'tenant')->create();
    $device = Device::factory()->for($company, 'tenant')->create();

    expect($admin->can('view', $device))->toBeTrue();
});

it('denies an admin a device of another company', function (): void {
    $admin = User::factory()->create();
    $foreignDevice = Device::factory()->create();

    expect($admin->can('view', $foreignDevice))->toBeFalse();
});
