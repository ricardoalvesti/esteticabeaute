<?php

namespace App\Domain\Fichas;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatusFicha: string implements HasColor, HasLabel
{
    case Rascunho = 'rascunho';
    case Assinada = 'assinada';
    case Finalizada = 'finalizada';
    case Revogada = 'revogada';
    case Substituida = 'substituida';

    public function getLabel(): string
    {
        return match ($this) {
            self::Rascunho => 'Rascunho',
            self::Assinada => 'Assinada pelo paciente',
            self::Finalizada => 'Finalizada',
            self::Revogada => 'Revogada',
            self::Substituida => 'Substituída',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Assinada => 'warning',
            self::Finalizada => 'success',
            self::Revogada => 'danger',
            default => 'gray',
        };
    }
}
