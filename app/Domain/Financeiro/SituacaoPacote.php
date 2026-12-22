<?php

namespace App\Domain\Financeiro;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SituacaoPacote: string implements HasColor, HasLabel
{
    case Ativo = 'ativo';
    case Concluido = 'concluido';
    case Vencido = 'vencido';
    case Encerrado = 'encerrado';
    case Cancelado = 'cancelado';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ativo => 'Ativo',
            self::Concluido => 'Concluído',
            self::Vencido => 'Vencido',
            self::Encerrado => 'Encerrado',
            self::Cancelado => 'Cancelado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ativo => 'success',
            self::Concluido => 'info',
            self::Vencido => 'danger',
            self::Encerrado, self::Cancelado => 'gray',
        };
    }
}
