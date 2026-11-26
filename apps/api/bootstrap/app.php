<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\ResolveClientIp;
use App\Http\Middleware\SecurityHeaders;
use App\Support\RuleViolation;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Client IP: derived from X-Forwarded-For by counting trusted hops from the right (see ClientIp).
        $middleware->prepend(ResolveClientIp::class);
        $middleware->append(SecurityHeaders::class);

        // Only the scheme/port headers are trusted from the proxy. NOT X-Forwarded-For or -Host, which clients can forge.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT);

        // Sanctum SPA (cookie) authentication for the React frontend, plus the general per-IP API limiter.
        $middleware->statefulApi();
        $middleware->throttleApi('api');

        // This is a JSON API: an unauthenticated request must produce a 401, never a redirect to a login page that doesn't exist.
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->alias(['admin' => EnsureAdmin::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // API clients always get JSON errors (401/403/404/422/429/500), never redirects or HTML stack traces.
        $exceptions->shouldRenderJsonWhen(
            fn ($request, \Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );

        // A refused business rule (event full, registration closed, ...) becomes a JSON message with its own status.
        $exceptions->render(fn (RuleViolation $e, Request $request) => response()->json(['message' => $e->getMessage()], $e->status));

        // Generic 404 body: Laravel's default message names the internal model class.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'Not found.'], 404);
            }
        });
    })->create();
