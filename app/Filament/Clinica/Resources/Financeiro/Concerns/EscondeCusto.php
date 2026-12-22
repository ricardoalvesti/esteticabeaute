<?php

namespace App\Filament\Clinica\Resources\Financeiro\Concerns;

use App\Domain\Financeiro\PermissoesFinanceiro;

/**
 * O Filament manda ao navegador todos os atributos do registro, até os de campos escondidos.
 * Aqui o custo sai antes, para quem não administra o financeiro. Salvar não o altera.
 */
trait EscondeCusto
{
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (! PermissoesFinanceiro::administra(auth()->user())) {
            unset($data['custo']);
        }

        return $data;
    }
}
