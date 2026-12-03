<?php

namespace App\Http\Controllers;

use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\PermissoesFicha;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Fichas\TermoRenderizado;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Telas que o paciente segura (sem o menu da equipe) e documentos das fichas. */
class FichasController extends Controller
{
    public function termo(Request $request, int $id): View|RedirectResponse
    {
        $ficha = $this->ficha($request, $id);

        if (! $ficha->rascunho()) {
            return redirect(FichaResource::getUrl('view', ['record' => $ficha], panel: 'clinica'));
        }

        return view('fichas.termo', [
            'ficha' => $ficha,
            'textos' => TermoRenderizado::de($ficha),
            'selo' => FichaFluxo::selo($ficha),
            'pendencias' => FichaFluxo::pendencias($ficha),
            'voltar' => FichaResource::getUrl('anamnese', ['record' => $ficha], panel: 'clinica'),
        ]);
    }

    public function assinar(Request $request, int $id): RedirectResponse
    {
        $ficha = $this->ficha($request, $id);

        try {
            FichaFluxo::assinar(
                $ficha,
                (string) $request->input('selo'),
                ['termo' => $request->boolean('termo'), 'cuidados' => $request->boolean('cuidados'), 'imagem' => $request->boolean('imagem')],
                (string) $request->input('assinatura'),
                $request->user(),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (FichaTravada) {
            // Toque duplo ou página antiga: a primeira assinatura continua valendo.
        } catch (FichaInvalida $e) {
            return back()->withInput($request->except('assinatura'))->withErrors(['assinatura' => $e->getMessage()]);
        }

        return redirect()->route('fichas.devolver', $ficha->id);
    }

    public function revogacao(Request $request, int $id): View|RedirectResponse
    {
        $ficha = $this->ficha($request, $id);

        if ($ficha->status !== StatusFicha::Assinada) {
            return redirect(FichaResource::getUrl('view', ['record' => $ficha], panel: 'clinica'));
        }

        return view('fichas.revogar', [
            'ficha' => $ficha,
            'textos' => TermoRenderizado::de($ficha),
            'voltar' => FichaResource::getUrl('view', ['record' => $ficha], panel: 'clinica'),
        ]);
    }

    public function revogar(Request $request, int $id): RedirectResponse
    {
        $ficha = $this->ficha($request, $id);

        try {
            FichaFluxo::revogar($ficha, (string) $request->input('assinatura'), $request->input('motivo'), $request->user());
        } catch (FichaTravada) {
            // Já revogada (toque duplo) ou finalizada: a tela da ficha mostra a situação.
        } catch (FichaInvalida $e) {
            return back()->withInput($request->except('assinatura'))->withErrors(['assinatura' => $e->getMessage()]);
        }

        return redirect()->route('fichas.devolver', $ficha->id);
    }

    public function devolver(Request $request, int $id): View
    {
        $ficha = $this->ficha($request, $id);

        return view('fichas.devolver', ['ficha' => $ficha, 'voltar' => FichaResource::getUrl('view', ['record' => $ficha], panel: 'clinica')]);
    }

    private function ficha(Request $request, int $id): Ficha
    {
        $ficha = Ficha::with('paciente')->findOrFail($id);

        abort_unless(PermissoesFicha::atende($request->user()), 403);

        return $ficha;
    }
}
