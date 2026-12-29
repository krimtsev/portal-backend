<?php

use App\Http\Middleware\CheckMaintenanceMode;
use App\Http\Middleware\CheckRole;
use App\Http\Middleware\DashboardContext;
use App\Http\Middleware\EnsureDashboardAccess;
use App\Http\Middleware\EnsureDashboardSection;
use App\Http\Middleware\ExternalUserAuth;
use App\Http\Middleware\TokenAuth;
use App\Responses\JsonResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->alias([
            'token.auth'        => TokenAuth::class,
            'external.user'     => ExternalUserAuth::class,
            'role'              => CheckRole::class,
            'dashboard.access'  => EnsureDashboardAccess::class,
            'dashboard.section' => EnsureDashboardSection::class,
            'dashboard.context' => DashboardContext::class,
            'maintenance'       => CheckMaintenanceMode::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Внешний сервис получает JSON даже без заголовка Accept
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/external/*') || $request->expectsJson()
        );

        $exceptions->render(function (HttpException $e) {
            if ($e->getStatusCode() === 503) {
                return JsonResponse::Maintenance();
            }

            return null;
        });
    })->create();
