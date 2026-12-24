<?php

namespace App\Domain\Relatorios;

use App\Domain\Relatorios\Lista\Aniversariantes;
use App\Domain\Relatorios\Lista\Atendimentos;
use App\Domain\Relatorios\Lista\Devedores;
use App\Domain\Relatorios\Lista\Faltas;
use App\Domain\Relatorios\Lista\LotesAplicados;
use App\Domain\Relatorios\Lista\NaoCobrados;
use App\Domain\Relatorios\Lista\NaoVoltaram;
use App\Domain\Relatorios\Lista\Pacotes;
use App\Domain\Relatorios\Lista\Procedimentos;
use App\Domain\Relatorios\Lista\Producao;
use App\Domain\Relatorios\Lista\Recebimentos;
use App\Domain\Relatorios\Lista\Retornos;
use App\Models\User;

/** Os relatórios, na ordem da tela. O valor aparece no endereço e no nome do arquivo. */
enum Relatorio: string
{
    case Atendimentos = 'atendimentos';
    case Procedimentos = 'procedimentos';
    case Faltas = 'faltas';
    case Retornos = 'retornos';
    case NaoVoltaram = 'nao-voltaram';
    case Aniversariantes = 'aniversariantes';
    case NaoCobrados = 'nao-cobrados';
    case Devedores = 'devedores';
    case Producao = 'producao';
    case Recebimentos = 'recebimentos';
    case Pacotes = 'pacotes';
    case Lotes = 'lotes';

    public function definicao(): Definicao
    {
        return match ($this) {
            self::Atendimentos => new Atendimentos,
            self::Procedimentos => new Procedimentos,
            self::Faltas => new Faltas,
            self::Retornos => new Retornos,
            self::NaoVoltaram => new NaoVoltaram,
            self::Aniversariantes => new Aniversariantes,
            self::NaoCobrados => new NaoCobrados,
            self::Devedores => new Devedores,
            self::Producao => new Producao,
            self::Recebimentos => new Recebimentos,
            self::Pacotes => new Pacotes,
            self::Lotes => new LotesAplicados,
        };
    }

    /** @return list<self> */
    public static function visiveis(User $u): array
    {
        return array_values(array_filter(self::cases(), fn (self $r) => $r->definicao()->pode($u)));
    }
}
