<?php

namespace App\Domain\Fiscal;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum SituacaoNota: string implements HasColor, HasLabel
{
    case Pendente = 'pendente';
    case Enviando = 'enviando';
    case Autorizada = 'autorizada';
    case Rejeitada = 'rejeitada';
    case Cancelada = 'cancelada';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pendente => 'Na fila',
            self::Enviando => 'Aguardando resposta',
            self::Autorizada => 'Autorizada',
            self::Rejeitada => 'Rejeitada',
            self::Cancelada => 'Cancelada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pendente, self::Enviando => 'warning',
            self::Autorizada => 'success',
            self::Rejeitada => 'danger',
            self::Cancelada => 'gray',
        };
    }
}
