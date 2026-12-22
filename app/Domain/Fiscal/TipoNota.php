<?php

namespace App\Domain\Fiscal;

use App\Domain\Financeiro\TipoItem;
use Filament\Support\Contracts\HasLabel;

enum TipoNota: string implements HasLabel
{
    case Nfse = 'nfse';
    case Nfce = 'nfce';

    public function getLabel(): string
    {
        return $this === self::Nfse ? 'Nota de serviço (NFS-e)' : 'Nota de produto (NFC-e)';
    }

    public function sigla(): string
    {
        return $this === self::Nfse ? 'NFS-e' : 'NFC-e';
    }

    public static function de(TipoItem $item): self
    {
        return $item === TipoItem::Produto ? self::Nfce : self::Nfse;
    }
}
