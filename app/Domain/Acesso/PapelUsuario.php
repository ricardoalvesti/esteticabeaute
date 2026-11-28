<?php

namespace App\Domain\Acesso;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum PapelUsuario: string implements HasColor, HasLabel
{
    case Admin = 'admin';
    case Profissional = 'profissional';
    case Recepcao = 'recepcao';

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Profissional => 'Profissional',
            self::Recepcao => 'Recepção',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Admin => 'accent',
            self::Profissional => 'primary',
            self::Recepcao => 'gray',
        };
    }
}
