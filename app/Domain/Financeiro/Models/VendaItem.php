<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Estoque\Models\CompraItem;
use App\Domain\Estoque\Models\EstoqueMovimento;
use App\Domain\Financeiro\TipoItem;
use App\Domain\Produtos\Models\Produto;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
            'comissao' => 'array',
        ];
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }

    /** A compra de onde veio o custo do produto, para saber o fornecedor. */
    public function compraItem(): BelongsTo
    {
        return $this->belongsTo(CompraItem::class);
    }

    /** De quem veio: o fornecedor dos lotes que saíram; sem estoque, o da última compra. */
    public function fornecedores(): string
    {
        $dosLotes = $this->movimentos()->with('lote.compraItem.compra.fornecedor')->get()->map(fn (EstoqueMovimento $m) => $m->lote?->compraItem?->compra?->fornecedor?->nome);

        return ($dosLotes->isNotEmpty() ? $dosLotes : collect([$this->compraItem?->compra?->fornecedor?->nome]))->filter()->unique()->join(', ');
    }

    /** O que saiu do estoque por causa deste item. */
    public function movimentos(): HasMany
    {
        return $this->hasMany(EstoqueMovimento::class)->whereNull('estornado_em');
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profissional_id');
    }
}
