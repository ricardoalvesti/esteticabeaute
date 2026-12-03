<?php

namespace App\Domain\Fichas;

use Filament\Support\Contracts\HasLabel;

/** Como a aplicação é registrada na ficha. */
enum TipoPlano: string implements HasLabel
{
    case Unidades = 'unidades';
    case Volume = 'volume';
    case Sessoes = 'sessoes';
    case Nenhum = 'nenhum';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unidades => 'Unidades por região',
            self::Volume => 'Volume (mL) por região',
            self::Sessoes => 'Sessões',
            self::Nenhum => 'Sem plano de tratamento',
        };
    }

    public function unidade(): string
    {
        return match ($this) {
            self::Volume => 'mL',
            self::Sessoes => 'frasco',
            default => 'U',
        };
    }
}
