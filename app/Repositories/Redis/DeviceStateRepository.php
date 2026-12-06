<?php

namespace App\Repositories\Redis;

use App\Repositories\Contracts\DeviceStateRepositoryInterface;
use App\Support\Data\DeviceState;
use App\Support\Data\ReadingData;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Redis\Connections\PhpRedisConnection;
use Illuminate\Support\Facades\Redis;

/**
 * Keys on the `device_state` connection:
 *
 * - `device:{id}:state` hash: last_seen_us / last_seen_at (server receive
 *   time), last_reading_id, last_recorded_us / last_recorded_at,
 *   temperature, lat, lng, battery.
 * - `devices:last_seen` sorted set: member device ID, score last-seen in
 *   microseconds (an integer below 2^53, so exact in Redis' doubles).
 * - `device:{id}:silent` flag: set once per silence period.
 */
class DeviceStateRepository implements DeviceStateRepositoryInterface
{
    private const string LAST_SEEN_KEY = 'devices:last_seen';

    /**
     * KEYS: state hash, last-seen sorted set, silent flag.
     * ARGV: device ID, seen µs, seen ISO, reading ID, recorded µs,
     * recorded ISO, temperature, lat, lng, battery ('' for null).
     */
    private const string RECORD_READING_SCRIPT = <<<'LUA'
        local seen = tonumber(ARGV[2])
        local current_seen = tonumber(redis.call('HGET', KEYS[1], 'last_seen_us') or '-1')
        if seen > current_seen then
            redis.call('HSET', KEYS[1], 'last_seen_us', ARGV[2], 'last_seen_at', ARGV[3])
            redis.call('ZADD', KEYS[2], seen, ARGV[1])
            redis.call('DEL', KEYS[3])
        end
        local recorded = tonumber(ARGV[5])
        local current_recorded = tonumber(redis.call('HGET', KEYS[1], 'last_recorded_us') or '-1')
        local current_reading = redis.call('HGET', KEYS[1], 'last_reading_id') or ''
        if recorded > current_recorded or (recorded == current_recorded and ARGV[4] > current_reading) then
            redis.call('HSET', KEYS[1],
                'last_reading_id', ARGV[4], 'last_recorded_us', ARGV[5], 'last_recorded_at', ARGV[6],
                'temperature', ARGV[7], 'lat', ARGV[8], 'lng', ARGV[9], 'battery', ARGV[10])
        end
        return 1
        LUA;

    /**
     * KEYS: last-seen sorted set, silent flag.
     * ARGV: device ID, expected last-seen µs, flag TTL seconds.
     */
    private const string CLAIM_SILENCE_SCRIPT = <<<'LUA'
        local score = redis.call('ZSCORE', KEYS[1], ARGV[1])
        if not score or tonumber(score) ~= tonumber(ARGV[2]) then
            return 0
        end
        if redis.call('SET', KEYS[2], '1', 'NX', 'EX', ARGV[3]) then
            return 1
        end
        return 0
        LUA;

    public function recordReading(ReadingData $reading, CarbonInterface $receivedAt): void
    {
        $this->redis()->eval(
            self::RECORD_READING_SCRIPT,
            3,
            $this->stateKey($reading->deviceId),
            self::LAST_SEEN_KEY,
            $this->silentKey($reading->deviceId),
            $reading->deviceId,
            $this->micros($receivedAt),
            $receivedAt->toImmutable()->utc()->toJSON(),
            $reading->readingId,
            $this->micros($reading->recordedAt),
            $reading->recordedAt->utc()->toJSON(),
            number_format($reading->temperature, 2, '.', ''),
            $reading->lat === null ? '' : number_format($reading->lat, 6, '.', ''),
            $reading->lng === null ? '' : number_format($reading->lng, 6, '.', ''),
            $reading->battery === null ? '' : (string) $reading->battery,
        );
    }

    public function find(string $deviceId): ?DeviceState
    {
        /** @var array<string, string> $state */
        $state = $this->redis()->hgetall($this->stateKey($deviceId));

        if (! isset($state['last_seen_at'], $state['last_recorded_at'], $state['last_reading_id'], $state['temperature'])) {
            return null;
        }

        return new DeviceState(
            lastSeenAt: CarbonImmutable::parse($state['last_seen_at']),
            lastReadingId: $state['last_reading_id'],
            lastRecordedAt: CarbonImmutable::parse($state['last_recorded_at']),
            temperature: $state['temperature'],
            lat: ($state['lat'] ?? '') === '' ? null : $state['lat'],
            lng: ($state['lng'] ?? '') === '' ? null : $state['lng'],
            battery: ($state['battery'] ?? '') === '' ? null : (int) $state['battery'],
        );
    }

    /**
     * @return array<string, int>
     */
    public function seenBefore(CarbonInterface $cutoff, int $limit): array
    {
        /** @var array<string, float> $scores */
        $scores = $this->redis()->zrangebyscore(self::LAST_SEEN_KEY, '-inf', '('.$this->micros($cutoff), [
            'withscores' => true,
            'limit' => ['offset' => 0, 'count' => $limit],
        ]);

        return array_map(fn (float|string $score): int => (int) $score, $scores);
    }

    public function claimSilence(string $deviceId, int $lastSeenMicros): bool
    {
        $ttlSeconds = (int) config('devices.silent_flag_ttl_days') * 86400;

        return (int) $this->redis()->eval(
            self::CLAIM_SILENCE_SCRIPT,
            2,
            self::LAST_SEEN_KEY,
            $this->silentKey($deviceId),
            $deviceId,
            (string) $lastSeenMicros,
            (string) $ttlSeconds,
        ) === 1;
    }

    public function releaseSilence(string $deviceId): void
    {
        $this->redis()->del($this->silentKey($deviceId));
    }

    public function forget(string $deviceId): void
    {
        $this->redis()->del($this->stateKey($deviceId), $this->silentKey($deviceId));
        $this->redis()->zrem(self::LAST_SEEN_KEY, $deviceId);
    }

    /**
     * The scripts rely on phpredis behaviour (the connection prefix is added
     * to EVAL keys); the return type makes any other client fail loudly.
     */
    private function redis(): PhpRedisConnection
    {
        return Redis::connection('device_state');
    }

    private function stateKey(string $deviceId): string
    {
        return "device:{$deviceId}:state";
    }

    private function silentKey(string $deviceId): string
    {
        return "device:{$deviceId}:silent";
    }

    /**
     * Microseconds since the epoch, as an integer string.
     */
    private function micros(CarbonInterface $moment): string
    {
        return $moment->format('Uu');
    }
}
