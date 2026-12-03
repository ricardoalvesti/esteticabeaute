<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enquanto o aparelho está na mão do paciente (termo ou revogação), nada do painel abre: só as telas daquela
 * ficha. A equipe volta digitando a própria senha. Assim o botão "voltar" não leva a dados de outros pacientes.
 */
class TravaTelaDoPaciente
{
    public const CHAVE = 'tela_do_paciente';

    private const LIBERADAS = ['fichas.termo', 'fichas.assinar', 'fichas.revogacao', 'fichas.revogar', 'fichas.devolver', 'fichas.destravar'];

    public function handle(Request $request, Closure $next): Response
    {
        $ficha = $request->hasSession() ? $request->session()->get(self::CHAVE) : null;

        if ($ficha === null || $request->routeIs('filament.clinica.auth.logout')) {
            return $next($request);
        }

        if ($request->routeIs(...self::LIBERADAS) && (int) $request->route('id') === (int) $ficha) {
            return $next($request);
        }

        return redirect()->route('fichas.devolver', $ficha);
    }
}
