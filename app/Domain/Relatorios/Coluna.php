<?php

namespace App\Domain\Relatorios;

final readonly class Coluna
{
    public function __construct(
        public string $chave,
        public string $titulo,
        public TipoColuna $tipo = TipoColuna::Texto,
        public bool $soma = false,
    ) {}
}
