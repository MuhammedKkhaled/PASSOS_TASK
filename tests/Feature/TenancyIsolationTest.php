<?php

use App\Models\Alert;
use App\Models\Company;
use App\Models\Device;
use App\Models\Reading;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function (): void {
    $this->companyA = Company::factory()->create();
    $this->companyB = Company::factory()->create();

    foreach ([$this->companyA, $this->companyB] as $company) {
        $device = Device::factory()->for($company, 'tenant')->create();
        User::factory()->for($company, 'tenant')->create();
        Reading::factory()->count(2)->for($device)->create();
        Alert::factory()->for($device)->create();
    }
});

it('scopes every tenant model to the current tenant', function (): void {
    tenancy()->initialize($this->companyA);

    expect(Device::count())->toBe(1)
        ->and(User::count())->toBe(1)
        ->and(Reading::count())->toBe(2)
        ->and(Alert::count())->toBe(1)
        ->and(Device::sole()->tenant_id)->toBe($this->companyA->id);
});

it('sees every tenant when tenancy is not initialized', function (): void {
    expect(Device::count())->toBe(2)
        ->and(Reading::count())->toBe(4);
});

it('fills tenant_id automatically when creating inside a tenant', function (): void {
    $device = $this->companyB->run(fn (): Device => Device::create(['name' => 'Box', 'serial' => 'SN-NEW']));

    expect($device->tenant_id)->toBe($this->companyB->id);
});

it('keeps reading_id unique across all tenants', function (): void {
    $readingId = Reading::query()->value('reading_id');
    $foreignDevice = Device::query()->where('tenant_id', $this->companyB->id)->sole();

    Reading::factory()->for($foreignDevice)->create(['reading_id' => $readingId]);
})->throws(UniqueConstraintViolationException::class);

it('allows only one alert per device, type and dedupe key', function (): void {
    $alert = Alert::query()->firstOrFail();

    Alert::factory()->for($alert->device)->create(['dedupe_key' => $alert->dedupe_key]);
})->throws(UniqueConstraintViolationException::class);
