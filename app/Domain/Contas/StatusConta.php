<?php

namespace App\Domain\Contas;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatusConta: string implements HasColor, HasLabel
{
    case Teste = 'teste';
    case Ativa = 'ativa';
    case Suspensa = 'suspensa';
    case Cancelada = 'cancelada';

    public function getLabel(): string
    {
        return match ($this) {
            self::Teste => 'Em teste',
            self::Ativa => 'Ativa',
            self::Suspensa => 'Suspensa',
            self::Cancelada => 'Cancelada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Teste => 'info',
            self::Ativa => 'success',
            self::Suspensa => 'warning',
            self::Cancelada => 'danger',
        };
    }

    /** A clínica só entra no sistema com a conta em teste ou ativa. */
    public function permiteAcesso(): bool
    {
        return in_array($this, [self::Teste, self::Ativa], true);
    }
}
