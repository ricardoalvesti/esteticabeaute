<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dinheiro que entrou por uma parcela. Não se exclui, só se estorna. */
class Recebimento extends Model
{
    use PertenceAConta;

    protected $table = 'recebimentos';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return [
            'valor' => 'decimal:2',
            'taxa' => 'decimal:2',
            'liquido' => 'decimal:2',
            'recebido_em' => 'date',
            'previsto_em' => 'date',
            'estornado_em' => 'datetime',
        ];
    }

    public function parcela(): BelongsTo
    {
        return $this->belongsTo(Parcela::class);
    }

    public function forma(): BelongsTo
    {
        return $this->belongsTo(FormaPagamento::class, 'forma_pagamento_id');
    }

    public function recebidoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recebido_por');
    }

    public function estornadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'estornado_por');
    }
}
