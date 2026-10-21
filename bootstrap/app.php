<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\AssignErrorReference;
use App\Http\Middleware\EnsureUserIsApproved;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ValidateApiKey;
use App\Support\ErrorReference;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Inertia\Inertia;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Global middleware
        $middleware->prepend(AssignErrorReference::class);

        $middleware->append([
            HandleCors::class,
            ValidatePostSize::class,
            ConvertEmptyStringsToNull::class,
        ]);

        // Web middleware group
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // API middleware group - Add Sanctum stateful middleware for SPA session auth
        $middleware->api(prepend: [
            EnsureFrontendRequestsAreStateful::class,
        ]);

        $middleware->api(append: [
            SubstituteBindings::class,
        ]);

        // Register middleware aliases
        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'approved' => EnsureUserIsApproved::class,
            'api.key' => ValidateApiKey::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->context(fn (): array => [
            'reference' => ErrorReference::current(),
            'user_id' => auth()->id(),
            'url' => request()->fullUrl(),
        ]);

        // Locally (APP_DEBUG) keep Laravel's detailed error pages. Elsewhere,
        // never show a bare "500 | Server Error" inside an Inertia modal:
        // render the Error page (or friendly JSON) with a reference code
        // that matches the Telescope entry.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
            $status = $response->getStatusCode();
            $wantsJson = $request->is('api/*') || ($request->expectsJson() && ! $request->header('X-Inertia'));

            if ($status === 419 && ! $wantsJson) {
                return back()->with('error', 'Your session expired while the page was open. Please try again.');
            }

            if (config('app.debug') || ! in_array($status, [403, 404, 500, 503], true)) {
                return $response;
            }

            $reference = $status >= 500 ? ErrorReference::current() : null;

            if ($wantsJson) {
                return $status >= 500
                    ? response()->json([
                        'message' => 'Something went wrong on our side. It has been logged, please try again in a moment.',
                        'reference' => $reference,
                    ], $status)
                    : $response;
            }

            return Inertia::render('Error', ['status' => $status, 'reference' => $reference])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
