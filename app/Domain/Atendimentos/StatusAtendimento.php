<?php

namespace App\Domain\Atendimentos;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

enum StatusAtendimento: string implements HasColor, HasIcon, HasLabel
{
    case Agendado = 'agendado';
    case Realizado = 'realizado';
    case Faltou = 'faltou';
    case Cancelado = 'cancelado';

    public function getLabel(): string
    {
        return match ($this) {
            self::Agendado => 'Agendado',
            self::Realizado => 'Realizado',
            self::Faltou => 'Faltou',
            self::Cancelado => 'Cancelado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Agendado => 'info',
            self::Realizado => 'success',
            self::Faltou => 'warning',
            self::Cancelado => 'gray',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Agendado => 'heroicon-o-clock',
            self::Realizado => 'heroicon-o-check-circle',
            self::Faltou => 'heroicon-o-exclamation-circle',
            self::Cancelado => 'heroicon-o-x-circle',
        };
    }
}
