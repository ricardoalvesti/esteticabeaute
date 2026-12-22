<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Financeiro\TipoForma;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Como o paciente paga. Não se exclui, só se desativa: os recebimentos apontam para ela. */
class FormaPagamento extends Model
{
    use PertenceAConta;

    protected $table = 'formas_pagamento';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = ['ativo' => true, 'taxa_percentual' => 0, 'dias_para_receber' => 0, 'ordem' => 99];

    protected function casts(): array
    {
        return ['tipo' => TipoForma::class, 'taxa_percentual' => 'decimal:2', 'ativo' => 'boolean'];
    }

    public function scopeAtivas(Builder $query): Builder
    {
        return $query->where('ativo', true)->orderBy('ordem')->orderBy('nome');
    }
}
