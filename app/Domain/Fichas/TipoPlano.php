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
            self::Unidades => 'Por região · U',
            self::Volume => 'Por região · mL',
            self::Sessoes => 'Sessões',
            self::Nenhum => 'Sem plano',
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
