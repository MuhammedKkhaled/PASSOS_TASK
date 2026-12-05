<?php

use App\Enums\TokenAbility;
use App\Models\Company;
use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::middleware(['api', 'auth:sanctum', 'tenant.token'])
        ->get('api/_tenancy/devices/{device}', fn (Device $device): array => [
            'device' => $device->id,
            'tenant' => tenant('id'),
        ]);

    $this->companyA = Company::factory()->create();
    $this->companyB = Company::factory()->create();
    $this->deviceA = Device::factory()->for($this->companyA, 'tenant')->create();
    $this->deviceB = Device::factory()->for($this->companyB, 'tenant')->create();
    $this->adminA = User::factory()->for($this->companyA, 'tenant')->create();
    $this->adminB = User::factory()->for($this->companyB, 'tenant')->create();
});

function adminToken(User $admin): string
{
    return $admin->createToken('test', TokenAbility::forAdmin())->plainTextToken;
}

it('initializes tenancy from an admin token', function (): void {
    $this->withToken(adminToken($this->adminA))
        ->getJson("/api/_tenancy/devices/{$this->deviceA->id}")
        ->assertOk()
        ->assertExactJson(['device' => $this->deviceA->id, 'tenant' => $this->companyA->id]);
});

it('initializes tenancy from a device token', function (): void {
    $token = $this->deviceB->createToken('test', TokenAbility::forDevice())->plainTextToken;

    $this->withToken($token)
        ->getJson("/api/_tenancy/devices/{$this->deviceB->id}")
        ->assertOk()
        ->assertJsonPath('tenant', $this->companyB->id);
});

it('returns 404 for another tenant\'s device because binding is tenant scoped', function (): void {
    $this->withToken(adminToken($this->adminA))
        ->getJson("/api/_tenancy/devices/{$this->deviceB->id}")
        ->assertNotFound()
        ->assertJsonPath('success', false);
});

it('ends tenancy after each request so the next token resolves its own tenant', function (): void {
    $this->withToken(adminToken($this->adminA))
        ->getJson("/api/_tenancy/devices/{$this->deviceA->id}")
        ->assertOk();

    expect(tenancy()->initialized)->toBeFalse();

    app('auth')->forgetGuards();

    $this->withToken(adminToken($this->adminB))
        ->getJson("/api/_tenancy/devices/{$this->deviceB->id}")
        ->assertOk()
        ->assertJsonPath('tenant', $this->companyB->id);
});

it('rejects requests without a token', function (): void {
    $this->getJson("/api/_tenancy/devices/{$this->deviceA->id}")
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Unauthenticated.');
});
