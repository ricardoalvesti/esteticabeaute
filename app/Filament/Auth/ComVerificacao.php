<?php

namespace App\Filament\Auth;

use App\Support\Turnstile;
use Filament\Schemas\Components\View;
use Illuminate\Validation\ValidationException;

/** Caixa de verificação da Cloudflare nas telas de acesso. */
trait ComVerificacao
{
    /** Resposta entregue pela caixa no navegador; fica fora de "data" para não ir junto com o formulário. */
    public ?string $verificacao = null;

    protected function campoVerificacao(): View
    {
        return View::make('filament.forms.verificacao')->visible(Turnstile::ligado());
    }

    protected function exigirVerificacao(): void
    {
        if (! Turnstile::ligado()) {
            return;
        }

        $resposta = $this->verificacao;

        // A resposta só vale uma vez: seja qual for o resultado, a caixa gera outra.
        $this->verificacao = null;
        $this->dispatch('es-verificacao-renovar');

        if (blank($resposta)) {
            throw ValidationException::withMessages(['verificacao' => 'Aguarde a verificação terminar e tente de novo.']);
        }

        if (! Turnstile::confere($resposta, request()->ip())) {
            throw ValidationException::withMessages(['verificacao' => 'Não conseguimos confirmar que você é uma pessoa. Atualize a página e tente de novo.']);
        }
    }
}
