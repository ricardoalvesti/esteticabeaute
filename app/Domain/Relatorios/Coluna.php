<?php

namespace App\Domain\Relatorios;

use App\Support\Dinheiro;

final readonly class Coluna
{
    public function __construct(
        public string $chave,
        public string $titulo,
        public TipoColuna $tipo = TipoColuna::Texto,
        public bool $soma = false,
    ) {}

    /** O valor da linha como se lê na tela e no PDF. */
    public function texto(mixed $valor): string
    {
        return match (true) {
            $valor === null => '',
            $this->tipo === TipoColuna::Data => $valor->format('d/m/Y'),
            $this->tipo === TipoColuna::DataHora => $valor->format('d/m/Y H:i'),
            $this->tipo === TipoColuna::Dinheiro => Dinheiro::formatar($valor),
            default => (string) $valor,
        };
    }
}
