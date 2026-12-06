<?php

namespace Tests\Concurrency;

use App\Enums\ReadingSource;
use App\Jobs\ProcessMqttReadingJob;
use App\Models\Device;
use App\Repositories\Contracts\DeviceRepositoryInterface;
use App\Services\AlertEvaluationService;
use App\Services\ReadingIngestionService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * Closures that run inside Concurrency::run() child processes.
 *
 * A child rebuilds each closure from its serialized form, including the
 * class ChildTasks was defined in, so they live in this autoloadable class ChildTasks
 * than in a Pest test (whose generated class ChildTasks cannot load). Each
 * one waits for `$startAt`, so all children start their work together.
 */
final class ChildTasks
{
    /**
     * Ingest readings through the shared service.
     *
     * @param  list<array<string, mixed>>  $readings
     * @return Closure(): list<string> the status of each reading
     */
    public static function ingest(string $deviceId, array $readings, ReadingSource $source, float $startAt): Closure
    {
        return static function () use ($deviceId, $readings, $source, $startAt): array {
            self::waitUntil($startAt);

            $device = Device::query()->withoutGlobalScopes()->findOrFail($deviceId);
            $result = app(ReadingIngestionService::class)->ingest($device, $readings, $source);

            return array_map(fn ($item): string => $item->status->value, $result->items);
        };
    }

    /**
     * POST the readings to the batch endpoint through the HTTP kernel.
     *
     * @param  list<array<string, mixed>>  $readings
     * @return Closure(): array{status: int, accepted: int}
     */
    public static function postBatch(string $token, array $readings, float $startAt): Closure
    {
        return static function () use ($token, $readings, $startAt): array {
            self::waitUntil($startAt);

            $kernel = app(Kernel::class);
            $request = Request::create('/api/v1/readings/batch', 'POST', server: [
                'HTTP_AUTHORIZATION' => "Bearer {$token}",
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
            ], content: (string) json_encode(['readings' => $readings]));
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);

            return [
                'status' => $response->getStatusCode(),
                'accepted' => (int) (json_decode((string) $response->getContent(), true)['data']['summary']['accepted'] ?? 0),
            ];
        };
    }

    /**
     * Run one ProcessMqttReadingJob per reading, as the subscriber would.
     *
     * @param  list<array<string, mixed>>  $readings
     * @return Closure(): null
     */
    public static function processMqttMessages(string $deviceId, array $readings, float $startAt): Closure
    {
        return static function () use ($deviceId, $readings, $startAt) {
            self::waitUntil($startAt);

            foreach ($readings as $reading) {
                ProcessMqttReadingJob::dispatchSync($deviceId, $reading, CarbonImmutable::now());
            }

            return null;
        };
    }

    /**
     * @return Closure(): int the command's exit code
     */
    public static function artisan(string $command, float $startAt): Closure
    {
        return static function () use ($command, $startAt): int {
            self::waitUntil($startAt);

            return Artisan::call($command);
        };
    }

    /**
     * Take the device's alert-evaluation lock and hold it for `$seconds`.
     *
     * @return Closure(): null
     */
    public static function holdEvaluationLock(string $deviceId, float $seconds, float $startAt): Closure
    {
        return static function () use ($deviceId, $seconds, $startAt) {
            self::waitUntil($startAt);

            DB::transaction(function () use ($deviceId, $seconds): void {
                app(DeviceRepositoryInterface::class)->lockForAlertEvaluation($deviceId);
                usleep((int) ($seconds * 1_000_000));
            });

            return null;
        };
    }

    /**
     * Evaluate the device's alerts and report how long it took.
     *
     * @param  list<string>  $readingIds
     * @return Closure(): float seconds
     */
    public static function timedEvaluation(string $deviceId, array $readingIds, float $startAt): Closure
    {
        return static function () use ($deviceId, $readingIds, $startAt): float {
            self::waitUntil($startAt);
            $started = microtime(true);

            app(AlertEvaluationService::class)->evaluate($deviceId, $readingIds);

            return microtime(true) - $started;
        };
    }

    /**
     * Insert readings (with jobs faked, so only the insert is timed) and
     * report how long it took.
     *
     * @param  list<array<string, mixed>>  $readings
     * @return Closure(): float seconds
     */
    public static function timedInsert(string $deviceId, array $readings, float $startAt): Closure
    {
        return static function () use ($deviceId, $readings, $startAt): float {
            Queue::fake();
            $device = Device::query()->withoutGlobalScopes()->findOrFail($deviceId);
            self::waitUntil($startAt);
            $started = microtime(true);

            app(ReadingIngestionService::class)->ingest($device, $readings, ReadingSource::Http);

            return microtime(true) - $started;
        };
    }

    private static function waitUntil(float $startAt): void
    {
        while (microtime(true) < $startAt) {
            usleep(1000);
        }
    }
}
