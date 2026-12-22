<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Financeiro\TipoItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fotografia do que foi vendido: nome, preço e custo do momento. Mudar o cadastro não altera o passado. */
class VendaItem extends Model
{
    use PertenceAConta;

    protected $table = 'venda_itens';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return [
            'tipo' => TipoItem::class,
            'preco_unitario' => 'decimal:2',
            'custo_unitario' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profissional_id');
    }
}
