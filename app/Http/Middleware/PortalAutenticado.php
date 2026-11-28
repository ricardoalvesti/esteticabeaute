<?php

namespace App\Http\Middleware;

use App\Domain\Contas\ContaAtual;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Portal\Models\PortalAcesso;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protege o portal do paciente. Define a clínica pela sessão do acesso (não pelo usuário da equipe)
 * e entrega o paciente em `$request->attributes->get('paciente')`. Qualquer falha manda para a tela "link inválido".
 */
class PortalAutenticado
{
    public function __construct(private readonly ContaAtual $contas) {}

    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->session()->get('portal_acesso_id');
        $acesso = $id ? PortalAcesso::porId((int) $id) : null;

        if (! $acesso || ! $acesso->valido()) {
            $request->session()->forget('portal_acesso_id');
            $this->contas->limpar();

            return redirect()->route('portal.invalido');
        }

        $this->contas->definirId($acesso->conta_id);

        $paciente = Paciente::find($acesso->paciente_id);

        if (! $paciente) {
            return redirect()->route('portal.invalido');
        }

        $request->attributes->set('paciente', $paciente);
        $request->attributes->set('portal_acesso', $acesso);

        $resposta = $next($request);

        // Página pessoal: não indexar, não guardar em cache e não vazar o endereço por referência.
        $resposta->headers->set('Referrer-Policy', 'no-referrer');
        $resposta->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $resposta->headers->set('Cache-Control', 'no-store, private');

        return $resposta;
    }
}
