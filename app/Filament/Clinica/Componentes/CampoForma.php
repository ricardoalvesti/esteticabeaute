<?php

namespace App\Filament\Clinica\Componentes;

use App\Domain\Financeiro\Models\FormaPagamento;
use Filament\Forms\Components\ToggleButtons;

/** Formas de pagamento ativas como botões, para escolher em um toque. */
class CampoForma
{
    public static function make(string $nome = 'forma_pagamento_id'): ToggleButtons
    {
        return ToggleButtons::make($nome)->label('Forma de pagamento')->inline()->required()
            ->options(fn () => FormaPagamento::ativas()->pluck('nome', 'id'));
    }
}
