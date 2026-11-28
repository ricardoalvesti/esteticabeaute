<?php

use App\Http\Middleware\CabecalhosDeSeguranca;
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
        $middleware->redirectGuestsTo('/login');

        // Atrás do proxy HTTPS (Caddy), o Laravel precisa confiar nele para enxergar https e o IP real do cliente.
        // TRUSTED_PROXIES: "*" (qualquer proxy; use só se a porta do app não é pública) ou lista de IPs/CIDR.
        $proxies = env('TRUSTED_PROXIES');
        if (filled($proxies)) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        $middleware->append(CabecalhosDeSeguranca::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
