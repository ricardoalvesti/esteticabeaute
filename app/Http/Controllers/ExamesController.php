<?php

namespace App\Http\Controllers;

use App\Domain\Exames\Models\ResultadoExame;
use App\Domain\Exames\Models\SolicitacaoExame;
use App\Domain\Suplementacao\Models\IndicacaoSuplementacao;
use App\Http\Controllers\Concerns\GeraPdf;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Rotas protegidas pelo login e pela clínica ativa: o ContaScope garante que só se alcança dado da própria clínica. */
class ExamesController extends Controller
{
    use GeraPdf;

    public function pdf(int $id): Response
    {
        $solicitacao = SolicitacaoExame::with(['paciente', 'profissional', 'exames' => fn ($q) => $q->orderBy('categoria')->orderBy('nome')])
            ->findOrFail($id);

        return $this->pdfDe(
            view('pdf.solicitacao-exames', ['solicitacao' => $solicitacao, 'clinica' => auth()->user()->conta])->render(),
            'solicitacao-exames-'.str($solicitacao->paciente->nome)->slug().'.pdf',
        );
    }

    public function suplementacaoPdf(int $id): Response
    {
        $indicacao = IndicacaoSuplementacao::with(['paciente', 'profissional', 'sintomas', 'itens.suplemento'])->findOrFail($id);

        return $this->pdfDe(
            view('pdf.indicacao-suplementacao', ['indicacao' => $indicacao, 'clinica' => auth()->user()->conta])->render(),
            'suplementacao-'.str($indicacao->paciente->nome)->slug().'.pdf',
        );
    }

    public function arquivo(int $id): Response
    {
        $resultado = ResultadoExame::findOrFail($id);
        $disco = Storage::disk('docs');

        abort_unless($disco->exists($resultado->arquivo), 404);

        // Quem da equipe abre um envio do paciente, conferiu.
        if ($resultado->origem === 'paciente' && $resultado->revisado_em === null) {
            $resultado->forceFill(['revisado_em' => now()])->saveQuietly();
        }

        return $disco->response($resultado->arquivo, $resultado->nome_original ?: basename($resultado->arquivo), [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
