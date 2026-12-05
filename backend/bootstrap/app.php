<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\BusinessContextMiddleware;
use App\Http\Middleware\IdempotencyMiddleware;
use App\Http\Middleware\RequestId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            RequestId::class,
        ]);
        $middleware->alias([
            'business' => BusinessContextMiddleware::class,
            'idempotent' => IdempotencyMiddleware::class,
        ]);
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            BusinessContextMiddleware::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $json = function (string $code, string $message, int $status, array $details = []) {
            return response()->json([
                'error' => ['code' => $code, 'message' => $message, 'details' => $details],
            ], $status);
        };

        $exceptions->render(function (ApiException $exception, Request $request) use ($json) {
            if (! $request->is('api/*')) {
                return null;
            }

            return $json($exception->errorCode, $exception->getMessage(), $exception->status, $exception->details);
        });

        $exceptions->render(function (ValidationException $exception, Request $request) use ($json) {
            if (! $request->is('api/*')) {
                return null;
            }

            return $json('validation_failed', 'The request is invalid.', 422, $exception->errors());
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) use ($json) {
            if (! $request->is('api/*')) {
                return null;
            }

            return $json('unauthenticated', 'Sign in again.', 401);
        });

        $exceptions->render(function (AuthorizationException $exception, Request $request) use ($json) {
            if (! $request->is('api/*')) {
                return null;
            }

            return $json('forbidden', 'You cannot do that.', 403);
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $exception, Request $request) use ($json) {
            if (! $request->is('api/*')) {
                return null;
            }

            return $json('not_found', 'Not found.', 404);
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) use ($json) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $exception->getStatusCode();

            return $json($status === 429 ? 'too_many_requests' : 'http_error', $exception->getMessage() ?: 'Request failed.', $status);
        });
    })->create();
