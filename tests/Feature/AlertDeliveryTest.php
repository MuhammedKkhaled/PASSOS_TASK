<?php

use App\Contracts\Notifiers\AlertNotifier;
use App\Enums\AlertStatus;
use App\Enums\ReadingSource;
use App\Jobs\DeliverAlertJob;
use App\Models\Alert;
use App\Models\Company;
use App\Models\Device;
use App\Notifiers\FakeFailingAlertNotifier;
use App\Notifiers\LogAlertNotifier;
use App\Services\ReadingIngestionService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Log::spy();
});

/**
 * Run the job the way a worker does: up to $tries attempts, then failed().
 */
function runDeliveryAttempts(Alert $alert): void
{
    $job = new DeliverAlertJob($alert->id);

    for ($attempt = 1; $attempt <= $job->tries; $attempt++) {
        try {
            app()->call([$job, 'handle']);

            return;
        } catch (Throwable $exception) {
            if ($attempt === $job->tries) {
                $job->failed($exception);
            }
        }
    }
}

function useFakeFailingNotifier(int $failures): void
{
    config(['alerts.notifier' => 'fake_failing', 'alerts.fake_failures' => $failures]);
}

it('is configured for three attempts with backoff on the notifications queue', function (): void {
    $job = new DeliverAlertJob(42);

    expect($job->tries)->toBe(3)
        ->and($job->backoff())->toBe([10, 30, 90])
        ->and($job->queue)->toBe('notifications')
        ->and($job->uniqueId())->toBe('42')
        ->and($job->tags())->toBe(['alert:42']);
});

it('delivers a pending alert and logs it', function (): void {
    $alert = Alert::factory()->create();

    DeliverAlertJob::dispatchSync($alert->id);

    $alert->refresh();
    expect($alert->status)->toBe(AlertStatus::Delivered)
        ->and($alert->delivery_attempts)->toBe(1)
        ->and($alert->delivered_at)->not->toBeNull()
        ->and($alert->last_error)->toBeNull();
    Log::shouldHaveReceived('info')
        ->withArgs(fn (string $message, array $context): bool => $message === 'Alert notification sent' && $context['alert_id'] === $alert->id)
        ->once();
});

it('delivers after transient failures, recording every attempt', function (): void {
    useFakeFailingNotifier(2);
    $alert = Alert::factory()->create();

    runDeliveryAttempts($alert);

    $alert->refresh();
    expect($alert->status)->toBe(AlertStatus::Delivered)
        ->and($alert->delivery_attempts)->toBe(3)
        ->and($alert->last_error)->toContain('attempt 2');
});

it('marks the alert failed when every attempt fails, without losing it', function (): void {
    useFakeFailingNotifier(10);
    $alert = Alert::factory()->create();

    runDeliveryAttempts($alert);

    $alert->refresh();
    expect($alert->status)->toBe(AlertStatus::Failed)
        ->and($alert->delivery_attempts)->toBe(3)
        ->and($alert->failed_at)->not->toBeNull()
        ->and($alert->last_error)->toContain('Simulated notifier failure')
        ->and($alert->delivered_at)->toBeNull();
    Log::shouldHaveReceived('error')
        ->withArgs(fn (string $message, array $context): bool => $message === 'Alert delivery failed' && $context['attempts'] === 3)
        ->once();
});

it('never re-sends an alert that is no longer pending', function (string $state): void {
    $alert = Alert::factory()->{$state}()->create();
    $notifier = Mockery::mock(AlertNotifier::class);
    $notifier->shouldNotReceive('send');
    app()->instance(AlertNotifier::class, $notifier);

    DeliverAlertJob::dispatchSync($alert->id);

    expect($alert->fresh()->status)->toBe($alert->status);
})->with(['delivered', 'failed']);

it('does not overwrite a delivered alert when a stale copy fails', function (): void {
    $alert = Alert::factory()->delivered()->create();

    (new DeliverAlertJob($alert->id))->failed(new RuntimeException('late failure'));

    expect($alert->fresh()->status)->toBe(AlertStatus::Delivered);
});

it('queues one delivery per alert while one is pending', function (): void {
    Queue::fake();

    DeliverAlertJob::dispatch(7);
    DeliverAlertJob::dispatch(7);
    DeliverAlertJob::dispatch(8);

    Queue::assertPushed(DeliverAlertJob::class, 2);
});

it('re-queues only alerts that are still pending after five minutes', function (): void {
    Queue::fake();
    $stale = Alert::factory()->create(['created_at' => now()->subMinutes(6)]);
    Alert::factory()->create(['created_at' => now()->subMinutes(4)]);
    Alert::factory()->delivered()->create(['created_at' => now()->subHour()]);
    Alert::factory()->failed()->create(['created_at' => now()->subHour()]);

    $this->artisan('alerts:redispatch-stale')->assertSuccessful();

    Queue::assertPushed(DeliverAlertJob::class, 1);
    Queue::assertPushed(DeliverAlertJob::class, fn (DeliverAlertJob $job): bool => $job->alertId === $stale->id);
});

it('re-queues stale alerts of every tenant while no tenant is active', function (): void {
    Queue::fake();
    $alerts = Alert::factory()->count(2)->create(['created_at' => now()->subMinutes(10)]);

    expect($alerts->pluck('tenant_id')->unique())->toHaveCount(2);

    $this->artisan('alerts:redispatch-stale')->assertSuccessful();

    Queue::assertPushed(DeliverAlertJob::class, 2);
});

it('resolves the configured notifier', function (string $driver, string $class): void {
    config(['alerts.notifier' => $driver]);

    expect(app(AlertNotifier::class))->toBeInstanceOf($class);
})->with([
    'log' => ['log', LogAlertNotifier::class],
    'fake failing' => ['fake_failing', FakeFailingAlertNotifier::class],
]);

it('rejects an unknown notifier', function (): void {
    config(['alerts.notifier' => 'carrier-pigeon']);

    app(AlertNotifier::class);
})->throws(InvalidArgumentException::class, 'Unknown alert notifier [carrier-pigeon].');

it('turns three readings above the threshold into one delivered alert', function (): void {
    $company = Company::factory()->create(['alert_threshold' => '8.00']);
    $device = Device::factory()->for($company, 'tenant')->create();
    $payloads = collect([3, 2, 1])->map(fn (int $minutesAgo): array => readingPayload($device->id, [
        'recorded_at' => now()->subMinutes($minutesAgo)->toIso8601ZuluString(),
        'temperature' => 9.5,
    ]))->all();

    app(ReadingIngestionService::class)->ingest($device, $payloads, ReadingSource::Mqtt);

    $alert = Alert::sole();
    expect($alert->status)->toBe(AlertStatus::Delivered)
        ->and($alert->delivery_attempts)->toBe(1);
    Log::shouldHaveReceived('info')
        ->withArgs(fn (string $message): bool => $message === 'Alert notification sent')
        ->once();
});
