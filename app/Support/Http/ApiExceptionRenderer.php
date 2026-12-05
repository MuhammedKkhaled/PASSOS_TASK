<?php

namespace App\Support\Http;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every exception raised under `api/*` as the ApiResponse envelope.
 *
 * Laravel's handler calls render callbacks after `prepareException()`, so
 * ModelNotFoundException arrives here as NotFoundHttpException and
 * AuthorizationException as AccessDeniedHttpException (or an HttpException
 * carrying its custom status).
 */
final class ApiExceptionRenderer
{
    public function __invoke(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*') || $exception instanceof HttpResponseException) {
            return null;
        }

        return match (true) {
            $exception instanceof ValidationException => ApiResponse::error(
                'The given data was invalid.',
                $exception->status,
                $exception->errors(),
            ),
            $exception instanceof AuthenticationException => ApiResponse::error(
                'Unauthenticated.',
                Response::HTTP_UNAUTHORIZED,
            ),
            $exception instanceof HttpExceptionInterface => $this->renderHttpException($exception),
            default => $this->renderServerError($exception),
        };
    }

    private function renderHttpException(HttpExceptionInterface $exception): JsonResponse
    {
        $status = $exception->getStatusCode();

        $message = match ($status) {
            Response::HTTP_FORBIDDEN => $exception->getMessage() ?: 'This action is unauthorized.',
            Response::HTTP_NOT_FOUND => 'Resource not found.',
            Response::HTTP_TOO_MANY_REQUESTS => 'Too many requests.',
            default => $exception->getMessage() ?: (Response::$statusTexts[$status] ?? 'HTTP error.'),
        };

        return ApiResponse::error($message, $status, headers: $exception->getHeaders());
    }

    /**
     * Unexpected errors never leak details unless debug mode is on.
     */
    private function renderServerError(Throwable $exception): JsonResponse
    {
        if (! config('app.debug')) {
            return ApiResponse::error('Server error.', Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return ApiResponse::error(
            $exception->getMessage() ?: 'Server error.',
            Response::HTTP_INTERNAL_SERVER_ERROR,
            meta: [
                'debug' => [
                    'exception' => $exception::class,
                    'file' => $exception->getFile(),
                    'line' => $exception->getLine(),
                    'trace' => array_slice(explode("\n", $exception->getTraceAsString()), 0, 20),
                ],
            ],
        );
    }
}
