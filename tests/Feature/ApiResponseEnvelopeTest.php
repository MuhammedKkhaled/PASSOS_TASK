<?php

use App\Http\Controllers\Api\ApiController;
use App\Http\Resources\AlertResource;
use App\Models\Alert;
use App\Models\Device;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

/**
 * A concrete ApiController whose helpers the dummy routes call.
 */
function envelopeController(): ApiController
{
    return new class extends ApiController
    {
        /**
         * @param  array<int, mixed>  $arguments
         */
        public function __call($method, $arguments): JsonResponse|Response
        {
            return $this->{$method}(...$arguments);
        }
    };
}

beforeEach(function (): void {
    Route::middleware('api')->prefix('api/_envelope')->group(function (): void {
        Route::get('success', fn () => envelopeController()->success(['answer' => 42], 'Done.'));
        Route::post('created', fn () => envelopeController()->created(['id' => 7]));
        Route::delete('no-content', fn () => envelopeController()->noContent());
        Route::get('error', fn () => envelopeController()->error('Conflict.', 409, ['state' => ['Already done.']]));
        Route::post('validate', fn (Request $request) => $request->validate(['name' => ['required', 'string']]));
        Route::get('unauthenticated', fn () => throw new AuthenticationException);
        Route::get('forbidden', fn () => throw new AuthorizationException('Not your device.'));
        Route::get('missing-model', fn () => Device::query()->findOrFail('0193a0b5-5d55-7a4f-9a3b-1f2e3d4c5b6a'));
        Route::get('crash', fn () => throw new RuntimeException('Secret database password in message.'));
        Route::get('cursor', fn () => envelopeController()->paginated(
            AlertResource::collection(Alert::query()->orderByDesc('id')->cursorPaginate(2)),
            'Alerts retrieved.',
        ));
        Route::get('offset', fn () => envelopeController()->paginated(Device::query()->orderBy('serial')->paginate(2)));
    });
});

it('wraps success responses', function (): void {
    $this->getJson('/api/_envelope/success')
        ->assertOk()
        ->assertExactJson(['success' => true, 'message' => 'Done.', 'data' => ['answer' => 42], 'meta' => null, 'errors' => null]);
});

it('wraps created responses with 201', function (): void {
    $this->postJson('/api/_envelope/created')
        ->assertCreated()
        ->assertExactJson(['success' => true, 'message' => 'Created.', 'data' => ['id' => 7], 'meta' => null, 'errors' => null]);
});

it('returns an empty 204 for no content', function (): void {
    $this->deleteJson('/api/_envelope/no-content')->assertNoContent();
});

it('wraps explicit errors', function (): void {
    $this->getJson('/api/_envelope/error')
        ->assertStatus(409)
        ->assertExactJson(['success' => false, 'message' => 'Conflict.', 'data' => null, 'meta' => null, 'errors' => ['state' => ['Already done.']]]);
});

it('renders validation errors as 422', function (): void {
    $this->postJson('/api/_envelope/validate')
        ->assertUnprocessable()
        ->assertExactJson([
            'success' => false,
            'message' => 'The given data was invalid.',
            'data' => null,
            'meta' => null,
            'errors' => ['name' => ['The name field is required.']],
        ]);
});

it('renders exceptions with their status and a safe message', function (string $path, int $status, string $message): void {
    $this->getJson("/api/_envelope/{$path}")
        ->assertStatus($status)
        ->assertExactJson(['success' => false, 'message' => $message, 'data' => null, 'meta' => null, 'errors' => null]);
})->with([
    'unauthenticated' => ['unauthenticated', 401, 'Unauthenticated.'],
    'forbidden' => ['forbidden', 403, 'Not your device.'],
    'missing model' => ['missing-model', 404, 'Resource not found.'],
    'unknown route' => ['does-not-exist', 404, 'Resource not found.'],
]);

it('renders a wrong method as 405', function (): void {
    $this->postJson('/api/_envelope/success')
        ->assertMethodNotAllowed()
        ->assertJsonPath('success', false)
        ->assertJsonPath('data', null);
});

it('hides unexpected errors unless debug is on', function (): void {
    config(['app.debug' => false]);

    $this->getJson('/api/_envelope/crash')
        ->assertServerError()
        ->assertExactJson(['success' => false, 'message' => 'Server error.', 'data' => null, 'meta' => null, 'errors' => null]);
});

it('adds debug details to unexpected errors in debug mode', function (): void {
    config(['app.debug' => true]);

    $this->getJson('/api/_envelope/crash')
        ->assertServerError()
        ->assertJsonPath('message', 'Secret database password in message.')
        ->assertJsonPath('meta.debug.exception', RuntimeException::class);
});

it('describes cursor pagination in meta and resolves resources without a data wrapper', function (): void {
    $alerts = Alert::factory()->count(3)->create();

    $response = $this->getJson('/api/_envelope/cursor')->assertOk();

    expect($response->json('data.*.id'))->toBe([$alerts[2]->id, $alerts[1]->id])
        ->and($response->json('meta.pagination'))->toMatchArray(['type' => 'cursor', 'per_page' => 2, 'prev_cursor' => null, 'has_more' => true])
        ->and($response->json('meta.pagination.next_cursor'))->toBeString();
});

it('describes offset pagination in meta', function (): void {
    Device::factory()->count(3)->create();

    $this->getJson('/api/_envelope/offset?page=2')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.pagination', ['type' => 'offset', 'current_page' => 2, 'per_page' => 2, 'total' => 3, 'last_page' => 2]);
});

it('leaves non-API routes to the default handler', function (): void {
    Route::get('_envelope/web-crash', fn () => throw new RuntimeException('boom'));
    config(['app.debug' => false]);

    $response = $this->get('/_envelope/web-crash')->assertServerError();

    expect($response->headers->get('Content-Type'))->toContain('text/html');
});
