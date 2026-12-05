<?php

namespace App\Support\Http;

use App\Enums\PaginationType;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Http\Response;
use InvalidArgumentException;

/**
 * Builds the single JSON envelope used by every `api/*` response:
 * `{success, message, data, meta, errors}`.
 *
 * Used by both ApiController and the API exception renderer, so the shape
 * is defined in exactly one place.
 */
final class ApiResponse
{
    /**
     * @param  array<string, mixed>|null  $meta
     * @param  array<string, string>  $headers
     */
    public static function success(
        mixed $data = null,
        string $message = 'OK.',
        int $status = Response::HTTP_OK,
        ?array $meta = null,
        array $headers = [],
    ): JsonResponse {
        return self::envelope(true, $message, self::resolveData($data), $meta, null, $status, $headers);
    }

    /**
     * @param  array<string, mixed>|null  $errors
     * @param  array<string, mixed>|null  $meta
     * @param  array<string, string>  $headers
     */
    public static function error(
        string $message,
        int $status,
        ?array $errors = null,
        ?array $meta = null,
        array $headers = [],
    ): JsonResponse {
        return self::envelope(false, $message, null, $meta, $errors, $status, $headers);
    }

    public static function noContent(): Response
    {
        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * Wrap a cursor or length-aware paginator (or a resource collection
     * built from one) and describe it in `meta.pagination`.
     *
     * @param  ResourceCollection|CursorPaginator<array-key, mixed>|LengthAwarePaginator<array-key, mixed>  $items
     *
     * @throws InvalidArgumentException when no supported paginator is given
     */
    public static function paginated(
        ResourceCollection|CursorPaginator|LengthAwarePaginator $items,
        string $message = 'OK.',
    ): JsonResponse {
        $paginator = $items instanceof ResourceCollection ? $items->resource : $items;

        $pagination = match (true) {
            $paginator instanceof CursorPaginator => self::cursorMeta($paginator),
            $paginator instanceof LengthAwarePaginator => self::offsetMeta($paginator),
            default => throw new InvalidArgumentException(
                'paginated() expects a CursorPaginator or LengthAwarePaginator, got '.get_debug_type($paginator).'.'
            ),
        };

        $data = $items instanceof ResourceCollection ? $items : $paginator->items();

        return self::success($data, $message, meta: ['pagination' => $pagination]);
    }

    /**
     * @param  CursorPaginator<array-key, mixed>  $paginator
     * @return array{type: string, per_page: int, next_cursor: string|null, prev_cursor: string|null, has_more: bool}
     */
    private static function cursorMeta(CursorPaginator $paginator): array
    {
        return [
            'type' => PaginationType::Cursor->value,
            'per_page' => $paginator->perPage(),
            'next_cursor' => $paginator->nextCursor()?->encode(),
            'prev_cursor' => $paginator->previousCursor()?->encode(),
            'has_more' => $paginator->hasMorePages(),
        ];
    }

    /**
     * @param  LengthAwarePaginator<array-key, mixed>  $paginator
     * @return array{type: string, current_page: int, per_page: int, total: int, last_page: int}
     */
    private static function offsetMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'type' => PaginationType::Offset->value,
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }

    /**
     * Resolve API resources to plain arrays so the envelope, not the
     * resource's own `data` wrapper, owns the top-level shape.
     */
    private static function resolveData(mixed $data): mixed
    {
        if ($data instanceof JsonResource) {
            return $data->resolve(app(Request::class));
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     * @param  array<string, mixed>|null  $errors
     * @param  array<string, string>  $headers
     */
    private static function envelope(
        bool $success,
        string $message,
        mixed $data,
        ?array $meta,
        ?array $errors,
        int $status,
        array $headers,
    ): JsonResponse {
        return new JsonResponse([
            'success' => $success,
            'message' => $message,
            'data' => $data,
            'meta' => $meta,
            'errors' => $errors,
        ], $status, $headers);
    }
}
