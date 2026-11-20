<?php

use App\Shared\Exceptions\DomainException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (DomainException $exception, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                $statusCode = ($exception->getCode() >= 400 && $exception->getCode() < 600)
                    ? $exception->getCode()
                    : 400;

                return response()->json([
                    'success' => false,
                    'message' => $exception->getMessage(),
                    'errors' => null,
                ], $statusCode);
            }

            return null;
        });
    })->create();
