<?php

namespace App\Domain\Estoque\Models;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Estoque\TipoMovimento;
use App\Domain\Financeiro\Models\VendaItem;
use App\Domain\Produtos\Models\Produto;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Entrada (positiva) ou saída (negativa). Grava-se só por EstoqueFluxo; não se exclui, se estorna. */
class EstoqueMovimento extends Model
{
    use PertenceAConta;

    protected $table = 'estoque_movimentos';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['tipo' => TipoMovimento::class, 'quantidade' => 'decimal:2', 'custo' => 'decimal:2', 'dia' => 'date', 'estornado_em' => 'datetime'];
    }

    public function scopeAtivos(Builder $query): Builder
    {
        return $query->whereNull('estornado_em');
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(EstoqueLote::class, 'estoque_lote_id');
    }

    public function vendaItem(): BelongsTo
    {
        return $this->belongsTo(VendaItem::class);
    }

    public function mapa(): BelongsTo
    {
        return $this->belongsTo(MapaAplicacao::class, 'mapa_aplicacao_id')->withTrashed();
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
