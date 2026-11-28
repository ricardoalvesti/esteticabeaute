<?php

namespace App\Domain\Protocolos;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatusAcompanhamento: string implements HasColor, HasLabel
{
    case Ativo = 'ativo';
    case Concluido = 'concluido';
    case Cancelado = 'cancelado';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ativo => 'Em andamento',
            self::Concluido => 'Concluído',
            self::Cancelado => 'Cancelado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ativo => 'info',
            self::Concluido => 'success',
            self::Cancelado => 'gray',
        };
    }
}
