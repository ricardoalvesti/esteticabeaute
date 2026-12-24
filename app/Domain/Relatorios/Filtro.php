<?php

namespace App\Domain\Relatorios;

use Illuminate\Support\Carbon;

/** O que a pessoa escolheu na tela. As datas são dias de calendário, incluídos os dois. */
final readonly class Filtro
{
    public function __construct(
        public Carbon $de,
        public Carbon $ate,
        public ?int $profissionalId = null,
        public string $busca = '',
    ) {}
}
