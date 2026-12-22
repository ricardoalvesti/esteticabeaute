<?php

namespace App\Domain\Financeiro;

use Filament\Support\Contracts\HasLabel;

enum TipoForma: string implements HasLabel
{
    case Dinheiro = 'dinheiro';
    case Pix = 'pix';
    case Debito = 'debito';
    case Credito = 'credito';
    case Outro = 'outro';

    public function getLabel(): string
    {
        return match ($this) {
            self::Dinheiro => 'Dinheiro',
            self::Pix => 'Pix',
            self::Debito => 'Cartão de débito',
            self::Credito => 'Cartão de crédito',
            self::Outro => 'Outro',
        };
    }
}
