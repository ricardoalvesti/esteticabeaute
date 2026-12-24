<?php

namespace App\Domain\Relatorios;

use App\Domain\Relatorios\Lista\Atendimentos;
use App\Domain\Relatorios\Lista\NaoCobrados;
use App\Domain\Relatorios\Lista\Procedimentos;
use App\Domain\Relatorios\Lista\Producao;
use App\Models\User;

/** Os relatórios, na ordem da tela. O valor aparece no endereço e no nome do arquivo. */
enum Relatorio: string
{
    case Atendimentos = 'atendimentos';
    case Procedimentos = 'procedimentos';
    case NaoCobrados = 'nao-cobrados';
    case Producao = 'producao';

    public function definicao(): Definicao
    {
        return match ($this) {
            self::Atendimentos => new Atendimentos,
            self::Procedimentos => new Procedimentos,
            self::NaoCobrados => new NaoCobrados,
            self::Producao => new Producao,
        };
    }

    /** @return list<self> */
    public static function visiveis(User $u): array
    {
        return array_values(array_filter(self::cases(), fn (self $r) => $r->definicao()->pode($u)));
    }
}
