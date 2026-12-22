<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Estoque\Models\Compra;
use App\Domain\Estoque\Models\Fornecedor;
use App\Domain\Financeiro\SituacaoDespesa;
use App\Support\Fuso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Uma conta a pagar. Grava-se só por DespesaFluxo; não se exclui, se cancela, e o pagamento se estorna. */
class Despesa extends Model
{
    use PertenceAConta;

    protected $table = 'despesas';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['valor' => 'decimal:2', 'valor_pago' => 'decimal:2', 'vencimento' => 'date', 'pago_em' => 'date', 'cancelada_em' => 'datetime'];
    }

    public function situacao(): SituacaoDespesa
    {
        return match (true) {
            $this->cancelada_em !== null => SituacaoDespesa::Cancelada,
            $this->pago_em !== null => SituacaoDespesa::Paga,
            $this->vencimento->toDateString() < Fuso::hoje()->toDateString() => SituacaoDespesa::Atrasada,
            default => SituacaoDespesa::Aberta,
        };
    }

    public function scopeEmAberto(Builder $query): Builder
    {
        return $query->whereNull('cancelada_em')->whereNull('pago_em');
    }

    public function scopeAtrasadas(Builder $query): Builder
    {
        return $query->emAberto()->where('vencimento', '<', Fuso::hoje()->toDateString());
    }

    public function scopePagas(Builder $query): Builder
    {
        return $query->whereNull('cancelada_em')->whereNotNull('pago_em');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaDespesa::class, 'categoria_id');
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    public function compra(): BelongsTo
    {
        return $this->belongsTo(Compra::class);
    }

    public function forma(): BelongsTo
    {
        return $this->belongsTo(FormaPagamento::class, 'forma_pagamento_id');
    }
}
