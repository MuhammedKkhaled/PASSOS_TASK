<?php

namespace App\Services;

use App\Support\Data\ReadingData;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;

/**
 * The one rule set for a single reading, shared by the MQTT and HTTP paths.
 * Each reading is validated on its own, so one bad reading never rejects
 * the rest of a batch.
 */
class ReadingValidator
{
    /**
     * How far ahead of the server's clock recorded_at may be.
     */
    public const int MAX_FUTURE_SKEW_MINUTES = 5;

    /**
     * Accepted recorded_at layouts: ISO 8601 with a UTC offset (`Z` or
     * `±hh:mm`), with or without fractional seconds.
     *
     * @var list<string>
     */
    private const array TIMESTAMP_FORMATS = ['!Y-m-d\TH:i:sP', '!Y-m-d\TH:i:s.uP'];

    /**
     * Validate one submitted reading against the server time `$now`.
     *
     * @return ReadingData|MessageBag the normalized reading, or the errors
     */
    public function validate(mixed $item, CarbonInterface $now): ReadingData|MessageBag
    {
        if (! is_array($item)) {
            return new MessageBag(['reading' => ['The reading must be an object.']]);
        }

        $validator = Validator::make($item, $this->rules($now));

        if ($validator->fails()) {
            return $validator->errors();
        }

        return new ReadingData(
            deviceId: strtolower($item['device_id']),
            readingId: strtolower($item['reading_id']),
            recordedAt: $this->parseTimestamp($item['recorded_at'])->utc(),
            temperature: (float) $item['temperature'],
            lat: isset($item['lat']) ? (float) $item['lat'] : null,
            lng: isset($item['lng']) ? (float) $item['lng'] : null,
            battery: isset($item['battery']) ? (int) $item['battery'] : null,
        );
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(CarbonInterface $now): array
    {
        return [
            'device_id' => ['required', 'uuid'],
            'reading_id' => ['required', 'uuid'],
            'recorded_at' => ['required', 'string', $this->recordedAtRule($now)],
            'temperature' => ['required', 'numeric', 'between:-50,80'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'battery' => ['nullable', 'integer', 'between:0,100'],
        ];
    }

    /**
     * Laravel's date_format rule re-formats the parsed value and compares
     * strings, so it rejects valid ISO 8601 such as `Z` or milliseconds.
     * This rule parses strictly instead.
     *
     * @return Closure(string, mixed, Closure(string): mixed): void
     */
    private function recordedAtRule(CarbonInterface $now): Closure
    {
        $latestAllowed = $now->toImmutable()->addMinutes(self::MAX_FUTURE_SKEW_MINUTES);

        return function (string $attribute, mixed $value, Closure $fail) use ($latestAllowed): void {
            $recordedAt = is_string($value) ? $this->parseTimestamp($value) : null;

            if ($recordedAt === null) {
                $fail('The :attribute field must be an ISO 8601 timestamp with a UTC offset.');

                return;
            }

            if ($recordedAt->greaterThan($latestAllowed)) {
                $fail('The :attribute field must not be more than '.self::MAX_FUTURE_SKEW_MINUTES.' minutes in the future.');
            }
        };
    }

    /**
     * Strict parse: overflowing dates such as 30 February are rejected,
     * not rolled over.
     */
    private function parseTimestamp(string $value): ?CarbonImmutable
    {
        foreach (self::TIMESTAMP_FORMATS as $format) {
            $parsed = DateTimeImmutable::createFromFormat($format, $value);

            if ($parsed !== false && DateTimeImmutable::getLastErrors() === false) {
                return CarbonImmutable::instance($parsed);
            }
        }

        return null;
    }
}
