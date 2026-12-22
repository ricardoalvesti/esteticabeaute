<?php

namespace App\Domain\Estoque;

use Filament\Support\Contracts\HasLabel;

enum TipoMovimento: string implements HasLabel
{
    case Compra = 'compra';
    case Venda = 'venda';
    case Aplicacao = 'aplicacao';
    case Contagem = 'contagem';
    case Descarte = 'descarte';

    public function getLabel(): string
    {
        return match ($this) {
            self::Compra => 'Compra',
            self::Venda => 'Venda',
            self::Aplicacao => 'Aplicação',
            self::Contagem => 'Contagem',
            self::Descarte => 'Descarte',
        };
    }
}
