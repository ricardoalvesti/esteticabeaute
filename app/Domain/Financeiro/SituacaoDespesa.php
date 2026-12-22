<?php

namespace App\Domain\Financeiro;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SituacaoDespesa: string implements HasColor, HasLabel
{
    case Aberta = 'aberta';
    case Atrasada = 'atrasada';
    case Paga = 'paga';
    case Cancelada = 'cancelada';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Aberta => 'gray',
            self::Atrasada => 'danger',
            self::Paga => 'success',
            self::Cancelada => 'gray',
        };
    }
}
