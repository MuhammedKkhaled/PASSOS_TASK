<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Http\ApiResponse;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Http\Response;

/**
 * Base class for every API controller. Controllers call
 * `$request->validated()`, one service method, and one of these helpers.
 */
abstract class ApiController extends Controller
{
    protected function success(mixed $data = null, string $message = 'OK.', int $status = Response::HTTP_OK): JsonResponse
    {
        return ApiResponse::success($data, $message, $status);
    }

    protected function created(mixed $data = null, string $message = 'Created.'): JsonResponse
    {
        return ApiResponse::success($data, $message, Response::HTTP_CREATED);
    }

    protected function noContent(): Response
    {
        return ApiResponse::noContent();
    }

    /**
     * @param  array<string, mixed>|null  $errors
     */
    protected function error(string $message, int $status, ?array $errors = null): JsonResponse
    {
        return ApiResponse::error($message, $status, $errors);
    }

    /**
     * Fills `meta.pagination` as cursor or offset depending on the paginator.
     *
     * @param  ResourceCollection|CursorPaginator<array-key, mixed>|LengthAwarePaginator<array-key, mixed>  $items
     */
    protected function paginated(
        ResourceCollection|CursorPaginator|LengthAwarePaginator $items,
        string $message = 'OK.',
    ): JsonResponse {
        return ApiResponse::paginated($items, $message);
    }
}
