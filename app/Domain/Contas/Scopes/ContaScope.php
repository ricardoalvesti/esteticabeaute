<?php

namespace App\Domain\Contas\Scopes;

use App\Domain\Contas\ContaAtual;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Filtra pela clínica ativa; sem clínica ativa não devolve nada (falha fechada). */
class ContaScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $contaId = app(ContaAtual::class)->id();
        $coluna = $model->getTable().'.conta_id';

        $contaId === null
            ? $builder->whereRaw('1 = 0')
            : $builder->where($coluna, $contaId);
    }
}
