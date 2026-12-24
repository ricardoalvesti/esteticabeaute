<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeçalhos de segurança básicos em todas as respostas. Não sobrescreve o que a rota já definiu
 * (o portal do paciente, por exemplo, pede Referrer-Policy: no-referrer).
 * Não define CSP: o Filament/Livewire usam scripts embutidos; uma CSP precisa ser desenhada e testada à parte.
 */
class CabecalhosDeSeguranca
{
    public function handle(Request $request, Closure $next): Response
    {
        $resposta = $next($request);

        $padrao = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()',
        ];

        // Só a página inicial pode aparecer em buscadores; entrada, sistema e portal ficam de fora.
        if (! $request->routeIs('site.*')) {
            $padrao['X-Robots-Tag'] = 'noindex, nofollow';
        }

        // HSTS só com HTTPS de verdade e em produção: em desenvolvimento travaria o navegador em https.
        if ($request->isSecure() && app()->environment('production')) {
            $padrao['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($padrao as $nome => $valor) {
            if (! $resposta->headers->has($nome)) {
                $resposta->headers->set($nome, $valor);
            }
        }

        return $resposta;
    }
}
