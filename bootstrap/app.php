<?php

use App\Http\Middleware\ActiveAccount;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/api/session');
        $middleware->alias(['active' => ActiveAccount::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Illuminate\Database\UniqueConstraintViolationException $error, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Ya existe un registro con estos datos.'], 409);
            }
            return null;
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $error) => $request->is('api/*') || $request->expectsJson()
        );
    })
    ->create();
