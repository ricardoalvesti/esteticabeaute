<?php

namespace App\Domain\Relatorios;

use App\Models\User;
use Filament\Support\Icons\Heroicon;

/** Um relatório: como se apresenta, quem abre e os dados. */
interface Definicao
{
    public function titulo(): string;

    public function descricao(): string;

    /** Título do grupo na lista: Atendimentos, Pacientes, Dinheiro, Segurança. */
    public function assunto(): string;

    public function icone(): Heroicon;

    /** Falso quando mostra a situação de hoje. */
    public function usaPeriodo(): bool;

    public function usaProfissional(): bool;

    public function pode(User $u): bool;

    public function dados(Filtro $f, User $u): Dados;
}
