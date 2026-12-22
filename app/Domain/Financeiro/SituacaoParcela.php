<?php

namespace App\Domain\Financeiro;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SituacaoParcela: string implements HasColor, HasLabel
{
    case Aberta = 'aberta';
    case Parcial = 'parcial';
    case Atrasada = 'atrasada';
    case Paga = 'paga';
    case Dispensada = 'dispensada';
    case Cancelada = 'cancelada';

    public function getLabel(): string
    {
        return match ($this) {
            self::Aberta => 'Em aberto',
            self::Parcial => 'Recebida em parte',
            self::Atrasada => 'Atrasada',
            self::Paga => 'Paga',
            self::Dispensada => 'Dispensada',
            self::Cancelada => 'Cancelada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Aberta => 'info',
            self::Parcial => 'warning',
            self::Atrasada => 'danger',
            self::Paga => 'success',
            self::Dispensada, self::Cancelada => 'gray',
        };
    }
}
