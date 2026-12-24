<?php

namespace App\Http\Middleware;

use App\Domain\Contas\ContaAtual;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Define a clínica da requisição a partir do usuário logado. Clínica suspensa ou cancelada
 * não entra: o usuário sai da sessão e vê um aviso claro na tela de entrada.
 */
class DefinirContaAtual
{
    public function __construct(private readonly ContaAtual $contas) {}

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = Auth::guard('web')->user();

        if (! $usuario || ! $usuario->conta_id) {
            $this->contas->limpar();

            return $next($request);
        }

        $conta = $usuario->conta;

        if (! $conta || ! $conta->permiteAcesso()) {
            $this->contas->limpar();
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/login')->with('aviso_acesso', 'O acesso desta clínica está suspenso. Fale com o suporte Harmonisys.');
        }

        $this->contas->definir($conta);

        return $next($request);
    }
}
