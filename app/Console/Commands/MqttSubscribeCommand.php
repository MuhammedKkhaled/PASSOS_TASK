<?php

namespace App\Console\Commands;

use App\Services\MqttMessageHandler;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Laravel\Telescope\Telescope;
use PhpMqtt\Client\ConnectionManager;
use PhpMqtt\Client\Contracts\MqttClient as MqttClientContract;
use PhpMqtt\Client\Exceptions\MqttClientException;
use PhpMqtt\Client\MqttClient;
use Throwable;

/**
 * Long-running ingestor: subscribes to every device's readings with QoS 1
 * on a persistent session (fixed client ID, clean_session=false, see
 * config/mqtt-client.php) and queues each message for ProcessMqttReadingJob.
 *
 * QoS 1 is at-least-once, so the broker may redeliver after a crash; the
 * unique reading_id makes that harmless. The client acknowledges a message
 * just before the handler queues it, so a crash in between can lose that
 * one message.
 *
 * Messages are handled by a "message received" handler, not a subscribe
 * callback: php-mqtt registers subscribe callbacks only once the SUBACK
 * arrives, but on reconnect the broker sends the messages it queued for the
 * persistent session before that, and they would be acknowledged and
 * dropped.
 */
class MqttSubscribeCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'mqtt:subscribe';

    /**
     * @var string
     */
    protected $description = 'Subscribe to device readings over MQTT and queue each message for ingestion';

    private bool $shouldStop = false;

    private ?MqttClientContract $client = null;

    private ConnectionManager $connections;

    public function handle(MqttMessageHandler $handler, ConnectionManager $connections): int
    {
        $this->connections = $connections;

        $this->stopTelescopeRecording();

        $this->trap([SIGTERM, SIGINT], function (): void {
            $this->shouldStop = true;
            $this->client?->interrupt();
        });

        $topic = (string) config('ingestion.mqtt.topic');
        $failedAttempts = 0;

        while (! $this->shouldStop) {
            try {
                $this->client = $this->connections->connection();
                $this->client->registerMessageReceivedEventHandler(
                    fn (MqttClientContract $client, string $topic, string $message) => $this->queueMessage($handler, $topic, $message),
                );
                $this->client->subscribe($topic, null, MqttClient::QOS_AT_LEAST_ONCE);

                if ($this->shouldStop) {
                    break;
                }

                $failedAttempts = 0;
                Log::info('MQTT subscriber listening', ['topic' => $topic]);
                $this->components->info("Listening on [{$topic}]. Press Ctrl+C to stop.");

                $this->client->loop(true);
            } catch (MqttClientException $exception) {
                $this->disconnectQuietly();

                if ($this->shouldStop) {
                    break;
                }

                $delay = $this->reconnectDelay($failedAttempts++);
                Log::warning('MQTT subscriber connection lost', [
                    'error' => $exception->getMessage(),
                    'retry_in_seconds' => $delay,
                ]);
                $this->components->warn("Connection lost ({$exception->getMessage()}). Retrying in {$delay}s.");
                $this->sleepUnlessStopped($delay);
            }
        }

        $this->disconnectQuietly();
        Log::info('MQTT subscriber stopped');
        $this->components->info('Stopped.');

        return self::SUCCESS;
    }

    /**
     * The client swallows exceptions thrown by handlers, so log them here.
     * The message was already acknowledged, so a failure here loses it.
     */
    private function queueMessage(MqttMessageHandler $handler, string $topic, string $message): void
    {
        try {
            $handler->handle($topic, $message, CarbonImmutable::now());
        } catch (Throwable $exception) {
            Log::error('MQTT message could not be queued', [
                'topic' => $topic,
                'bytes' => strlen($message),
                'exception' => $exception,
            ]);
        }
    }

    /**
     * Telescope buffers entries until a command ends, so this never-ending
     * command would leak memory. Jobs it queues are still recorded by the
     * worker that runs them.
     */
    private function stopTelescopeRecording(): void
    {
        if (class_exists(Telescope::class)) {
            Telescope::stopRecording();
        }
    }

    /**
     * Exponential backoff: 1, 2, 4, … seconds, capped by config.
     */
    private function reconnectDelay(int $failedAttempts): int
    {
        $maxDelay = (int) config('ingestion.mqtt.reconnect_max_delay_seconds');

        return (int) min(2 ** min($failedAttempts, 10), $maxDelay);
    }

    private function sleepUnlessStopped(int $seconds): void
    {
        $deadline = microtime(true) + $seconds;

        while (! $this->shouldStop && microtime(true) < $deadline) {
            usleep(100_000);
        }
    }

    private function disconnectQuietly(): void
    {
        try {
            $this->connections->disconnect();
        } catch (MqttClientException) {
            // The connection is already gone.
        }

        $this->client = null;
    }
}
