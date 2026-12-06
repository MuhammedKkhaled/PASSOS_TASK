<?php

use App\Enums\AlertStatus;
use App\Enums\AlertType;
use App\Enums\ReadingSource;
use App\Jobs\DeliverAlertJob;
use App\Models\Alert;
use App\Models\Company;
use App\Models\Device;
use App\Repositories\Contracts\DeviceStateRepositoryInterface;
use App\Services\ReadingIngestionService;
use App\Support\Data\ReadingData;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

beforeEach(function (): void {
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-05T12:00:00Z'));

    $this->company = Company::factory()->create();
    $this->device = Device::factory()->for($this->company, 'tenant')->create();
});

function reportNow(Device $device): void
{
    app(ReadingIngestionService::class)->ingest($device, [readingPayload($device->id)], ReadingSource::Mqtt);
}

function detectSilent(): void
{
    test()->artisan('devices:detect-silent')->assertSuccessful();
}

it('raises one silent alert once a device stops reporting for 15 minutes', function (): void {
    reportNow($this->device);

    $this->travel(15)->minutes();
    detectSilent();
    expect(Alert::count())->toBe(0);

    $this->travel(1)->second();
    detectSilent();

    $alert = Alert::sole();
    expect($alert->type)->toBe(AlertType::DeviceSilent)
        ->and($alert->status)->toBe(AlertStatus::Pending)
        ->and($alert->device_id)->toBe($this->device->id)
        ->and($alert->tenant_id)->toBe($this->company->id)
        ->and($alert->dedupe_key)->toBe('1796472000000000')
        ->and($alert->episode_started_at->toJSON())->toBe('2026-12-05T12:00:00.000000Z')
        ->and($alert->triggered_at->toJSON())->toBe('2026-12-05T12:15:00.000000Z')
        ->and($alert->threshold)->toBeNull();
    Queue::assertPushedOn('notifications', DeliverAlertJob::class, fn (DeliverAlertJob $job): bool => $job->alertId === $alert->id);
});

it('raises a single alert across repeated runs', function (): void {
    reportNow($this->device);
    $this->travel(20)->minutes();

    detectSilent();
    $this->travel(1)->minute();
    detectSilent();
    $this->travel(1)->hour();
    detectSilent();

    expect(Alert::count())->toBe(1);
    Queue::assertPushed(DeliverAlertJob::class, 1);
});

it('resets after a new reading, so the next silence alerts again', function (): void {
    reportNow($this->device);
    $this->travel(20)->minutes();
    detectSilent();

    reportNow($this->device);
    detectSilent();
    expect(Alert::count())->toBe(1);

    $this->travel(16)->minutes();
    detectSilent();

    expect(Alert::query()->where('type', AlertType::DeviceSilent)->count())->toBe(2)
        ->and(Alert::query()->pluck('dedupe_key')->unique())->toHaveCount(2);
});

it('never alerts for a device that never reported', function (): void {
    $this->travel(1)->day();

    detectSilent();

    expect(Alert::count())->toBe(0);
});

it('does not alert for an inactive device', function (): void {
    reportNow($this->device);
    $this->device->update(['is_active' => false]);
    $this->travel(20)->minutes();

    detectSilent();

    expect(Alert::count())->toBe(0);
});

it('forgets the state of a device that no longer exists', function (): void {
    $states = app(DeviceStateRepositoryInterface::class);
    $deletedId = fake()->uuid();
    $states->recordReading(
        new ReadingData($deletedId, fake()->uuid(), CarbonImmutable::now(), 4.0, null, null, null),
        CarbonImmutable::now(),
    );
    $this->travel(20)->minutes();

    detectSilent();

    expect(Alert::count())->toBe(0)
        ->and($states->find($deletedId))->toBeNull();
});

it('relies on the unique dedupe key when the silent flag is gone', function (): void {
    reportNow($this->device);
    $this->travel(20)->minutes();
    detectSilent();

    Redis::connection('device_state')->del("device:{$this->device->id}:silent");
    detectSilent();

    expect(Alert::count())->toBe(1);
});
