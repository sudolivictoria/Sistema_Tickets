<?php

use App\Http\Middleware\CheckRole;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    // Registra /broadcasting/auth y carga routes/channels.php.
    // Sin esto, los canales privados (ticket.{id}) nunca podian autorizarse.
    ->withBroadcasting(
        __DIR__ . '/../routes/channels.php',
        ['middleware' => ['web', 'auth']],
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(fn() => route('login'));

        //---revalida en cada request que la cuenta siga activa; sin esto, un usuario
        //---desactivado con la cookie "recuérdame" todavía válida podía re-loguearse solo
        $middleware->web(append: [EnsureUserIsActive::class]);

        $middleware->alias([
            'role' => CheckRole::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'test-directo',
        ]);
    })

    ->withExceptions(function (Exceptions $exceptions) {
    $exceptions->render(function (\Illuminate\Session\TokenMismatchException $e, $request) {
        //---en AJAX devolvemos JSON para que el front pueda renovar el token y reintentar
        if ($request->ajax() || $request->expectsJson()) {
            return response()->json([
                'message' => 'Tu sesión expiró. Recarga la página e inténtalo de nuevo.',
            ], 419);
        }
        return response()->view('errors.419', [], 419);
    });

        $exceptions->shouldRenderJsonWhen(function (Request $request, \Throwable $e) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return true;
            }
            return false;
        });
    })->create();
