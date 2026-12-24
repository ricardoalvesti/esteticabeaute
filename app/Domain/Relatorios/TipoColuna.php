<?php

namespace App\Domain\Relatorios;

/** O que a coluna traz. As linhas guardam o valor cru; cada saída (tela, CSV, Excel, PDF) formata do seu jeito. */
enum TipoColuna
{
    case Texto;
    case Paciente;
    case Data;      // Carbon ou null
    case DataHora;  // Carbon
    case Dinheiro;  // centavos ou null
    case Numero;
    case Selo;
    case Barra;     // 0 a 100, só na tela
    case WhatsApp;  // endereço ou null, só na tela

    /** Só faz sentido na tela: não vai para arquivo. */
    public function soNaTela(): bool
    {
        return $this === self::Barra || $this === self::WhatsApp;
    }

    /** A busca olha esta coluna? */
    public function pesquisavel(): bool
    {
        return in_array($this, [self::Texto, self::Paciente, self::Selo], true);
    }

    public function aDireita(): bool
    {
        return $this === self::Dinheiro || $this === self::Numero;
    }
}
