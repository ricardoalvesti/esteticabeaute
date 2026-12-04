<?php

namespace App\Http\Controllers;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Exames\Models\ResultadoExame;
use App\Domain\Exames\Models\SolicitacaoExame;
use App\Domain\Portal\Models\PortalAcesso;
use App\Support\Fuso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Portal do paciente. Tudo aqui é filtrado pelo paciente do acesso e pela clínica ativa (ContaScope). */
class PortalController extends Controller
{
    public function entrar(Request $request, string $token): RedirectResponse
    {
        $acesso = strlen($token) === 48 ? PortalAcesso::porToken($token) : null;

        if (! $acesso || ! $acesso->valido()) {
            return redirect()->route('portal.invalido');
        }

        $acesso->registrarAcesso();

        // Troca de sessão: o token sai da barra de endereço e não fica no histórico.
        $request->session()->regenerate();
        $request->session()->put('portal_acesso_id', $acesso->id);

        return redirect()->route('portal.inicio');
    }

    public function invalido(): View
    {
        return view('portal.invalido');
    }

    public function inicio(Request $request): View
    {
        $paciente = $request->attributes->get('paciente');

        $proximos = Atendimento::query()->with('procedimento')
            ->where('paciente_id', $paciente->id)
            ->where('status', StatusAtendimento::Agendado->value)
            ->where('data_hora', '>=', Fuso::agora())
            ->orderBy('data_hora')->limit(5)->get();

        $solicitacoes = SolicitacaoExame::query()->with(['exames', 'resultados'])
            ->where('paciente_id', $paciente->id)
            ->orderByDesc('solicitada_em')->limit(5)->get();

        $enviados = ResultadoExame::query()->with('exame')
            ->where('paciente_id', $paciente->id)->where('origem', 'paciente')
            ->orderByDesc('created_at')->limit(5)->get();

        return view('portal.inicio', [
            'paciente' => $paciente,
            'clinica' => $paciente->conta,
            'proximos' => $proximos,
            'solicitacoes' => $solicitacoes,
            'enviados' => $enviados,
        ]);
    }

    /** A foto do próprio paciente. O middleware já definiu a clínica; não há como pedir a foto de outra pessoa. */
    public function foto(Request $request): Response
    {
        $paciente = $request->attributes->get('paciente');

        abort_unless($paciente->foto_path && Storage::disk('docs')->exists($paciente->foto_path), 404);

        return Storage::disk('docs')->response($paciente->foto_path, null, ['Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function confirmar(Request $request, int $id): RedirectResponse
    {
        $a = $this->atendimentoDoPaciente($request, $id);

        $a->forceFill(['confirmado_em' => now(), 'remarcacao_pedida_em' => null, 'remarcacao_motivo' => null])->saveQuietly();

        return back()->with('ok', 'Presença confirmada. Obrigado!');
    }

    public function remarcar(Request $request, int $id): RedirectResponse
    {
        $dados = $request->validate(['motivo' => ['nullable', 'string', 'max:300']]);
        $a = $this->atendimentoDoPaciente($request, $id);

        $a->forceFill(['remarcacao_pedida_em' => now(), 'remarcacao_motivo' => $dados['motivo'] ?? null, 'confirmado_em' => null])->saveQuietly();

        return back()->with('ok', 'Pedido enviado. A clínica vai entrar em contato para combinar um novo horário.');
    }

    public function enviarExame(Request $request): RedirectResponse
    {
        $paciente = $request->attributes->get('paciente');

        $dados = $request->validate([
            'arquivo' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png'],
            'exame_id' => ['nullable', 'integer'],
            'coletado_em' => ['nullable', 'date', 'before_or_equal:'.Fuso::hoje()->toDateString()],
        ], [
            'arquivo.required' => 'Escolha o arquivo do exame.',
            'arquivo.max' => 'O arquivo é grande demais (máximo 10 MB).',
            'arquivo.mimes' => 'Envie um PDF ou uma foto (JPG ou PNG).',
            'arquivo.mimetypes' => 'Envie um PDF ou uma foto (JPG ou PNG).',
            'coletado_em.before_or_equal' => 'A data da coleta não pode ser no futuro.',
        ]);

        // Só aceita exame que a clínica tenha pedido a este paciente (ou "outro exame").
        $exameId = null;
        $solicitacaoId = null;

        if (! empty($dados['exame_id'])) {
            $solicitacao = SolicitacaoExame::query()
                ->where('paciente_id', $paciente->id)
                ->whereHas('exames', fn ($q) => $q->where('exames.id', $dados['exame_id']))
                ->orderByDesc('solicitada_em')->first();

            if ($solicitacao) {
                $exameId = (int) $dados['exame_id'];
                $solicitacaoId = $solicitacao->id;
            }
        }

        $arquivo = $request->file('arquivo');
        $caminho = $arquivo->storeAs(
            'resultados/'.$paciente->conta_id,
            str()->random(40).'.'.$arquivo->extension(),
            'docs',
        );

        ResultadoExame::create([
            'paciente_id' => $paciente->id,
            'exame_id' => $exameId,
            'solicitacao_exame_id' => $solicitacaoId,
            'coletado_em' => $dados['coletado_em'] ?? null,
            'arquivo' => $caminho,
            'nome_original' => str($arquivo->getClientOriginalName())->limit(120, '')->toString(),
            'origem' => 'paciente',
        ]);

        return back()->with('ok', 'Exame enviado! A clínica vai conferir o arquivo.');
    }

    public function sair(Request $request): RedirectResponse
    {
        $request->session()->forget('portal_acesso_id');
        $request->session()->regenerate();

        return redirect()->route('portal.invalido')->with('saiu', true);
    }

    private function atendimentoDoPaciente(Request $request, int $id): Atendimento
    {
        return Atendimento::query()
            ->where('paciente_id', $request->attributes->get('paciente')->id)
            ->where('status', StatusAtendimento::Agendado->value)
            ->where('data_hora', '>=', Fuso::agora())
            ->findOrFail($id);
    }
}
