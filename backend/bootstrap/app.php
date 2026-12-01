<?php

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
        $middleware->alias([
            'payments.available' => \App\Http\Middleware\EnsurePaymentsAvailable::class,
            'staff' => \App\Http\Middleware\EnsureConsultantIsStaff::class,
            'solo.cliente' => \App\Http\Middleware\BloquearVistaComoCliente::class,
        ]);

        // Stripe firma sus webhooks con STRIPE_WEBHOOK_SECRET; no manda token CSRF.
        $middleware->validateCsrfTokens(except: [
            'stripe/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
