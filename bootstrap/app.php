<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // atrás do Cloudflare/Nginx: respeita X-Forwarded-Proto para gerar links https
        $middleware->trustProxies(at: '*');
        $middleware->alias([
            'account' => \App\Http\Middleware\ResolveAccount::class,
            'superadmin' => \App\Http\Middleware\EnsureSuperAdmin::class,
        ]);
        // tenant precisa estar definido ANTES do route model binding
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\ResolveAccount::class,
        );
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\EnsureSuperAdmin::class,
        );
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('app.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // erros "de negócio": já aparecem para o usuário e nos logs de integração
        $exceptions->dontReport([
            \App\Exceptions\IntegrationException::class,
            \App\Exceptions\LimitReachedException::class,
        ]);
        $exceptions->render(function (\App\Exceptions\IntegrationException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
            return back()->withInput()->with('error', $e->getMessage());
        });
    })->create();
