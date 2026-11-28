<?php

namespace App\Http\Controllers;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Http\Controllers\Concerns\GeraPdf;
use Symfony\Component\HttpFoundation\Response;

/** Rota protegida pelo login e pela clínica ativa: o ContaScope só devolve mapas da própria clínica. */
class MapasAplicacaoController extends Controller
{
    use GeraPdf;

    public function pdf(int $id): Response
    {
        $mapa = MapaAplicacao::with(['paciente', 'profissional'])->findOrFail($id);

        return $this->pdfDe(
            view('pdf.mapa-aplicacao', ['mapa' => $mapa, 'clinica' => auth()->user()->conta])->render(),
            'mapa-aplicacao-'.str($mapa->paciente->nome)->slug().'.pdf',
        );
    }
}
