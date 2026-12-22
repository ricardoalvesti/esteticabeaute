<?php

namespace App\Domain\Estoque\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Produtos\Models\Produto;
use App\Support\Dinheiro;
use App\Support\Fuso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Uma entrada de produto com lote e validade. O saldo é a soma dos movimentos ativos. */
class EstoqueLote extends Model
{
    use PertenceAConta;

    /** Com quantos dias de antecedência avisar o vencimento. */
    public const DIAS_DE_AVISO = 60;

    protected $table = 'estoque_lotes';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['validade' => 'date', 'quantidade' => 'decimal:2', 'custo_total' => 'decimal:2'];
    }

    /** Lotes que ainda têm produto, com o saldo já somado. */
    public function scopeComSaldo(Builder $query): Builder
    {
        return $query->withSum('movimentosAtivos as saldo_soma', 'quantidade')
            ->whereRaw('(select coalesce(sum(m.quantidade), 0) from estoque_movimentos m where m.estoque_lote_id = estoque_lotes.id and m.estornado_em is null) > 0');
    }

    /** Ainda tem produto e venceu ou vence em breve. */
    public function scopeAVencer(Builder $query): Builder
    {
        return $query->comSaldo()->where('validade', '<=', Fuso::hoje()->addDays(self::DIAS_DE_AVISO)->toDateString());
    }

    /** Em centésimos da unidade do produto. */
    public function saldo(): int
    {
        return Dinheiro::doBanco((string) (array_key_exists('saldo_soma', $this->attributes) ? $this->attributes['saldo_soma'] : $this->movimentosAtivos()->sum('quantidade')));
    }

    /** Vale até o fim do dia da validade. */
    public function vencidoEm(Carbon $dia): bool
    {
        return $this->validade !== null && $this->validade->toDateString() < $dia->toDateString();
    }

    public function movimentosAtivos(): HasMany
    {
        return $this->hasMany(EstoqueMovimento::class)->whereNull('estornado_em');
    }

    public function produto(): BelongsTo
    {
        return $this->belongsTo(Produto::class);
    }

    public function compraItem(): BelongsTo
    {
        return $this->belongsTo(CompraItem::class);
    }
}
