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
use App\Http\Controllers\Concerns\GeraPdf;
use App\Http\Middleware\TravaTelaDoPaciente;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Telas que o paciente segura (sem o menu da equipe) e documentos das fichas. */
class FichasController extends Controller
{
    use GeraPdf;

    public function termo(Request $request, int $id): View|RedirectResponse
    {
        $ficha = $this->ficha($request, $id);

        if (! $ficha->rascunho()) {
            return redirect(FichaResource::getUrl('view', ['record' => $ficha], panel: 'clinica'));
        }

        $pendencias = FichaFluxo::pendencias($ficha);

        if (! $pendencias) {
            $request->session()->put(TravaTelaDoPaciente::CHAVE, $ficha->id);
        }

        return view('fichas.termo', [
            'ficha' => $ficha,
            'textos' => TermoRenderizado::de($ficha),
            'selo' => FichaFluxo::selo($ficha),
            'pendencias' => $pendencias,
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

        if ($ficha->status !== StatusFicha::Assinada || ! $ficha->temRevogacao()) {
            return redirect(FichaResource::getUrl('view', ['record' => $ficha], panel: 'clinica'));
        }

        $request->session()->put(TravaTelaDoPaciente::CHAVE, $ficha->id);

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

        return view('fichas.devolver', [
            'ficha' => $ficha,
            'travada' => $request->session()->has(TravaTelaDoPaciente::CHAVE),
            'voltar' => FichaResource::getUrl('view', ['record' => $ficha], panel: 'clinica'),
        ]);
    }

    /** A equipe pega o aparelho de volta: confere a senha de quem está logado e libera o painel. */
    public function destravar(Request $request, int $id): RedirectResponse
    {
        $ficha = $this->ficha($request, $id);

        if (! Hash::check((string) $request->input('senha'), $request->user()->password)) {
            return back()->withErrors(['senha' => 'Senha incorreta.']);
        }

        $request->session()->forget(TravaTelaDoPaciente::CHAVE);

        return redirect(FichaResource::getUrl('view', ['record' => $ficha], panel: 'clinica'));
    }

    public function etiqueta(Request $request, int $id, int $mapa, int $n): Response
    {
        $caminho = $this->ficha($request, $id)->mapas()->findOrFail($mapa)->fotos_etiquetas[$n] ?? null;

        abort_unless($caminho && Storage::disk('docs')->exists($caminho), 404);

        return Storage::disk('docs')->response($caminho, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Foto do rosto ou do procedimento guardada na pasta da ficha. */
    public function imagem(Request $request, int $id): Response
    {
        $ficha = $this->ficha($request, $id);
        $caminho = (string) $request->query('p');

        abort_unless(preg_match('#^mapas/'.$ficha->conta_id.'/'.$ficha->id.'/[A-Za-z0-9]{40}\.jpg$#', $caminho) && Storage::disk('docs')->exists($caminho), 404);

        return Storage::disk('docs')->response($caminho, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function pdf(Request $request, int $id): Response
    {
        $ficha = $this->ficha($request, $id, excluidas: true);

        return $this->pdfDe(
            view('pdf.ficha', ['ficha' => $ficha])->render(),
            'ficha-'.str($ficha->nome().' '.$ficha->paciente->nome)->slug().'.pdf',
        );
    }

    private function ficha(Request $request, int $id, bool $excluidas = false): Ficha
    {
        $ficha = Ficha::with('paciente')->when($excluidas, fn ($query) => $query->withTrashed())->findOrFail($id);

        abort_unless(PermissoesFicha::atende($request->user()), 403);

        return $ficha;
    }
}
