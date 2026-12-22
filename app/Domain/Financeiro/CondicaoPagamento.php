<?php

namespace App\Domain\Financeiro;

use Filament\Support\Contracts\HasLabel;

enum CondicaoPagamento: string implements HasLabel
{
    case Agora = 'agora';
    case Sinal = 'sinal';
    case Depois = 'depois';

    public function getLabel(): string
    {
        return match ($this) {
            self::Agora => 'Recebido agora',
            self::Sinal => 'Sinal agora',
            self::Depois => 'Receber depois',
        };
    }
}
