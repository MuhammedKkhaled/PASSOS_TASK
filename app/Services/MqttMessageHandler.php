<?php

namespace App\Services;

use App\Jobs\ProcessMqttReadingJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * The mqtt:subscribe callback. It only parses the message and queues it:
 * all real work happens in ProcessMqttReadingJob, so the subscriber keeps
 * up with the broker.
 */
class MqttMessageHandler
{
    private const string TOPIC_PATTERN = '#^devices/([^/]+)/readings$#';

    public function handle(string $topic, string $message, CarbonImmutable $receivedAt): void
    {
        if (preg_match(self::TOPIC_PATTERN, $topic, $matches) !== 1) {
            $this->drop('unexpected_topic', $topic, $message);

            return;
        }

        $payload = json_decode($message, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->drop('malformed_json', $topic, $message, json_last_error_msg());

            return;
        }

        if (! is_array($payload) || ($payload !== [] && array_is_list($payload))) {
            $this->drop('not_a_json_object', $topic, $message);

            return;
        }

        ProcessMqttReadingJob::dispatch($matches[1], $payload, $receivedAt);
    }

    private function drop(string $reason, string $topic, string $message, ?string $error = null): void
    {
        Log::warning('MQTT message dropped', array_filter([
            'reason' => $reason,
            'topic' => $topic,
            'error' => $error,
            'bytes' => strlen($message),
            'excerpt' => Str::limit($message, 200),
        ], fn (mixed $value): bool => $value !== null));
    }
}
