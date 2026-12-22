<?php

namespace App\Domain\Estoque\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Produtos\Models\Produto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Um produto da compra: quantas embalagens, quanto custou cada uma, lote e validade. */
class CompraItem extends Model
{
    use PertenceAConta;

    protected $table = 'compra_itens';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['custo_unitario' => 'decimal:2', 'custo_anterior' => 'decimal:2', 'total' => 'decimal:2', 'conteudo' => 'decimal:2', 'validade' => 'date'];
    }

    /** O item da compra ativa mais recente deste produto. */
    public static function ultimoDe(int $produtoId): ?self
    {
        return static::query()->select('compra_itens.*')->join('compras', 'compras.id', '=', 'compra_itens.compra_id')
            ->whereNull('compras.cancelada_em')->where('compra_itens.produto_id', $produtoId)
            ->orderByDesc('compras.data')->orderByDesc('compra_itens.id')->first();
    }

    public function compra(): BelongsTo
    {
        return $this->belongsTo(Compra::class);
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }
}
