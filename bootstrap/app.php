<?php

use App\Modules\Auth\Presentation\API\Middleware\EnsureCanUpdatePassword;
use App\Modules\Auth\Presentation\API\Middleware\EnsurePasswordChanged;
use App\Modules\Auth\Presentation\API\Middleware\EnsureUserIsActive;
use App\Shared\Exceptions\DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $appEnv = (string) env('APP_ENV', 'production');
        $rawTrustedProxies = trim((string) env('TRUSTED_PROXIES', ''));

        if ($rawTrustedProxies !== '') {
            $trustedProxies = $rawTrustedProxies === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $rawTrustedProxies))));
            $middleware->trustProxies(at: $trustedProxies);
        } elseif (in_array($appEnv, ['local', 'testing'], true)) {
            $middleware->trustProxies(at: '*');
        }

        $middleware->throttleApi('api');

        $middleware->alias([
            'user.active' => EnsureUserIsActive::class,
            'password.changed' => EnsurePasswordChanged::class,
            'password.updatable' => EnsureCanUpdatePassword::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'غير مصرح بالدخول. يرجى تسجيل الدخول أولاً.',
                    'errors' => null,
                ], 401);
            }

            return null;
        });

        $exceptions->render(function (ThrottleRequestsException $exception, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'عدد الطلبات كبير جداً. يرجى المحاولة لاحقاً.',
                    'errors' => null,
                ], 429, $exception->getHeaders());
            }

            return null;
        });

        $exceptions->render(function (InvalidSignatureException $exception, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'رابط الملف غير صالح أو تم التلاعب به.',
                    'errors' => null,
                ], 403);
            }

            return null;
        });

        $exceptions->render(function (UnauthorizedException|AuthorizationException $exception, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'ليس لديك الصلاحية لتنفيذ هذا الإجراء.',
                    'errors' => [
                        'code' => 'FORBIDDEN',
                    ],
                ], 403);
            }

            return null;
        });

        $exceptions->render(function (DomainException $exception, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                $statusCode = ($exception->getCode() >= 400 && $exception->getCode() < 600)
                    ? $exception->getCode()
                    : 400;

                return response()->json([
                    'success' => false,
                    'message' => $exception->getMessage(),
                    'errors' => $exception->errors(),
                ], $statusCode, $exception->headers());
            }

            return null;
        });
    })->create();
