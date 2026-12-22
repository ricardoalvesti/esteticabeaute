<?php

namespace App\Domain\Estoque\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Financeiro\Models\Despesa;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** O que foi pago ao fornecedor. Grava-se só por CompraFluxo; não se edita nem se exclui, só se cancela. */
class Compra extends Model
{
    use PertenceAConta;

    protected $table = 'compras';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['data' => 'date', 'total' => 'decimal:2', 'cancelada_em' => 'datetime'];
    }

    public function scopeAtivas(Builder $query): Builder
    {
        return $query->whereNull('cancelada_em');
    }

    public function itens(): HasMany
    {
        return $this->hasMany(CompraItem::class)->orderBy('id');
    }

    public function despesas(): HasMany
    {
        return $this->hasMany(Despesa::class)->orderBy('parcela');
    }

    public function fornecedor(): BelongsTo
    {
        return $this->belongsTo(Fornecedor::class);
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'criada_por');
    }

    public function canceladaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelada_por');
    }
}
