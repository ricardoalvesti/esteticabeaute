<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Financeiro\SituacaoParcela;
use App\Models\User;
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

    /** O que falta receber, no SQL. Igual a `saldo()`. */
    public const SALDO_SQL = 'valor - valor_recebido - valor_dispensado';

    protected $attributes = ['valor_recebido' => 0, 'valor_dispensado' => 0];

    protected function casts(): array
    {
        return ['vencimento' => 'date', 'valor' => 'decimal:2', 'valor_recebido' => 'decimal:2', 'valor_dispensado' => 'decimal:2', 'dispensada_em' => 'datetime'];
    }

    public function saldo(): int
    {
        return Dinheiro::doBanco($this->valor) - Dinheiro::doBanco($this->valor_recebido) - Dinheiro::doBanco($this->valor_dispensado);
    }

    public function situacao(): SituacaoParcela
    {
        return match (true) {
            $this->venda->cancelada_em !== null => SituacaoParcela::Cancelada,
            $this->saldo() <= 0 => $this->dispensada_em ? SituacaoParcela::Dispensada : SituacaoParcela::Paga,
            $this->vencimento->lt(Fuso::hoje()) => SituacaoParcela::Atrasada,
            Dinheiro::doBanco($this->valor_recebido) > 0 => SituacaoParcela::Parcial,
            default => SituacaoParcela::Aberta,
        };
    }

    public function scopeEmAberto(Builder $query): Builder
    {
        return $query->whereRaw(self::SALDO_SQL.' > 0')->whereHas('venda', fn ($query) => $query->whereNull('cancelada_em'));
    }

    public function scopeAtrasadas(Builder $query): Builder
    {
        return $query->emAberto()->where('vencimento', '<', Fuso::hoje()->toDateString());
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }

    public function dispensadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispensada_por');
    }

    public function recebimentos(): HasMany
    {
        return $this->hasMany(Recebimento::class)->orderBy('id');
    }
}
