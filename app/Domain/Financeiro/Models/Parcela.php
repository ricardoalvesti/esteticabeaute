<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Financeiro\SituacaoParcela;
use App\Support\Dinheiro;
use App\Support\Fuso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** O que o paciente deve à clínica, com vencimento. Compra parcelada no cartão não entra aqui: ele já pagou. */
class Parcela extends Model
{
    use PertenceAConta;

    protected $table = 'parcelas';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = ['valor_recebido' => 0];

    protected function casts(): array
    {
        return ['vencimento' => 'date', 'valor' => 'decimal:2', 'valor_recebido' => 'decimal:2'];
    }

    public function saldo(): int
    {
        return Dinheiro::doBanco($this->valor) - Dinheiro::doBanco($this->valor_recebido);
    }

    public function situacao(): SituacaoParcela
    {
        return match (true) {
            $this->venda->cancelada_em !== null => SituacaoParcela::Cancelada,
            $this->saldo() <= 0 => SituacaoParcela::Paga,
            $this->vencimento->lt(Fuso::hoje()) => SituacaoParcela::Atrasada,
            Dinheiro::doBanco($this->valor_recebido) > 0 => SituacaoParcela::Parcial,
            default => SituacaoParcela::Aberta,
        };
    }

    public function scopeEmAberto(Builder $query): Builder
    {
        return $query->whereColumn('valor_recebido', '<', 'valor')->whereHas('venda', fn ($query) => $query->whereNull('cancelada_em'));
    }

    public function scopeAtrasadas(Builder $query): Builder
    {
        return $query->emAberto()->where('vencimento', '<', Fuso::hoje()->toDateString());
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }

    public function recebimentos(): HasMany
    {
        return $this->hasMany(Recebimento::class)->orderBy('id');
    }
}
