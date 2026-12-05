<?php

use App\Enums\ReadingSource;
use App\Enums\TokenAbility;
use App\Jobs\EvaluateDeviceAlertsJob;
use App\Models\Company;
use App\Models\Device;
use App\Models\Reading;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Queue::fake();

    $this->company = Company::factory()->create();
    $this->device = Device::factory()->for($this->company, 'tenant')->create();
    $this->token = $this->device->createToken('test', TokenAbility::forDevice())->plainTextToken;
});

/**
 * POST a batch with the given bearer token. Guards are reset first, so
 * each request authenticates from its own token.
 *
 * @param  array<string, mixed>  $body
 */
function postBatch(string $token, array $body): TestResponse
{
    app('auth')->forgetGuards();

    return test()->withToken($token)->postJson(route('api.v1.readings.batch'), $body);
}

it('stores a batch and reports every reading', function (): void {
    $readings = [readingPayload($this->device->id), readingPayload($this->device->id)];

    postBatch($this->token, ['readings' => $readings])
        ->assertOk()
        ->assertExactJson([
            'success' => true,
            'message' => 'Readings processed.',
            'data' => [
                'summary' => ['accepted' => 2, 'duplicate' => 0, 'invalid' => 0],
                'results' => [
                    ['index' => 0, 'reading_id' => $readings[0]['reading_id'], 'status' => 'accepted'],
                    ['index' => 1, 'reading_id' => $readings[1]['reading_id'], 'status' => 'accepted'],
                ],
            ],
            'meta' => null,
            'errors' => null,
        ]);

    expect(Reading::count())->toBe(2)
        ->and(Reading::query()->pluck('source')->unique()->all())->toBe([ReadingSource::Http]);
    Queue::assertPushed(EvaluateDeviceAlertsJob::class, 1);
});

it('reports mixed statuses without rejecting the good readings', function (): void {
    $existing = readingPayload($this->device->id);
    postBatch($this->token, ['readings' => [$existing]])->assertOk();

    $fresh = readingPayload($this->device->id);
    $tooHot = readingPayload($this->device->id, ['temperature' => 81]);
    $foreignDevice = Device::factory()->create();
    $foreign = readingPayload($foreignDevice->id);

    $response = postBatch($this->token, ['readings' => [$fresh, $existing, $tooHot, $fresh, $foreign]])->assertOk();

    expect($response->json('data.summary'))->toBe(['accepted' => 1, 'duplicate' => 2, 'invalid' => 2])
        ->and($response->json('data.results.*.status'))->toBe(['accepted', 'duplicate', 'invalid', 'duplicate', 'invalid'])
        ->and($response->json('data.results.2.errors'))->toHaveKey('temperature')
        ->and($response->json('data.results.4'))->toMatchArray([
            'reading_id' => $foreign['reading_id'],
            'errors' => ['device_id' => ['The device_id does not match the authenticated device.']],
        ])
        ->and($response->json('data.results.0'))->not->toHaveKey('errors')
        ->and(Reading::count())->toBe(2)
        ->and(Reading::query()->where('device_id', $foreignDevice->id)->exists())->toBeFalse();
});

it('reports a retried batch as duplicates without storing anything twice', function (): void {
    $body = ['readings' => [readingPayload($this->device->id), readingPayload($this->device->id)]];

    postBatch($this->token, $body)->assertOk();
    postBatch($this->token, $body)
        ->assertOk()
        ->assertJsonPath('data.summary', ['accepted' => 0, 'duplicate' => 2, 'invalid' => 0]);

    expect(Reading::count())->toBe(2);
    Queue::assertPushed(EvaluateDeviceAlertsJob::class, 1);
});

it('rejects more than 500 readings', function (): void {
    $readings = array_map(fn (): array => readingPayload($this->device->id), range(1, 501));

    postBatch($this->token, ['readings' => $readings])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonPath('errors.readings', ['The readings field must not have more than 500 items.']);

    expect(Reading::count())->toBe(0);
});

it('accepts exactly 500 readings', function (): void {
    $readings = array_map(fn (): array => readingPayload($this->device->id), range(1, 500));

    postBatch($this->token, ['readings' => $readings])
        ->assertOk()
        ->assertJsonPath('data.summary.accepted', 500);
});

it('rejects a malformed batch envelope', function (array $body): void {
    postBatch($this->token, $body)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['readings'])
        ->assertJsonPath('data', null);
})->with([
    'missing readings' => [[]],
    'empty readings' => [['readings' => []]],
    'readings not a list' => [['readings' => ['first' => ['temperature' => 4]]]],
    'readings a string' => [['readings' => 'many']],
]);

it('marks readings that are not objects as invalid', function (): void {
    postBatch($this->token, ['readings' => ['oops', readingPayload($this->device->id)]])
        ->assertOk()
        ->assertJsonPath('data.results.0', ['index' => 0, 'reading_id' => null, 'status' => 'invalid', 'errors' => ['reading' => ['The reading must be an object.']]])
        ->assertJsonPath('data.results.1.status', 'accepted');
});

it('requires authentication', function (): void {
    $this->postJson(route('api.v1.readings.batch'), ['readings' => [readingPayload($this->device->id)]])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Unauthenticated.');
});

it('refuses admin tokens', function (): void {
    $admin = User::factory()->for($this->company, 'tenant')->create();
    $adminToken = $admin->createToken('test', TokenAbility::forAdmin())->plainTextToken;

    postBatch($adminToken, ['readings' => [readingPayload($this->device->id)]])
        ->assertForbidden()
        ->assertJsonPath('success', false);

    expect(Reading::count())->toBe(0);
});

it('refuses an inactive device', function (): void {
    $this->device->update(['is_active' => false]);

    postBatch($this->token, ['readings' => [readingPayload($this->device->id)]])
        ->assertForbidden()
        ->assertJsonPath('message', 'This device is inactive.');

    expect(Reading::count())->toBe(0);
});

it('rate limits each device separately', function (): void {
    config(['ingestion.http.batch_requests_per_minute' => 2]);
    $otherDevice = Device::factory()->for($this->company, 'tenant')->create();
    $otherToken = $otherDevice->createToken('test', TokenAbility::forDevice())->plainTextToken;

    postBatch($this->token, ['readings' => [readingPayload($this->device->id)]])->assertOk();
    postBatch($this->token, ['readings' => [readingPayload($this->device->id)]])->assertOk();

    postBatch($this->token, ['readings' => [readingPayload($this->device->id)]])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After')
        ->assertJsonPath('message', 'Too many requests.');

    postBatch($otherToken, ['readings' => [readingPayload($otherDevice->id)]])->assertOk();
});
