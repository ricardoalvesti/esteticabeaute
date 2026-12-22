<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Estoque\Models\Compra;
use App\Domain\Estoque\Models\EstoqueMovimento;
use App\Domain\Fiscal\Models\NotaEvento;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Pacientes\Models\Paciente;
use App\Models\User;
use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/** O que foi cobrado do paciente. Grava-se só por VendaFluxo; não se edita nem se exclui, só se cancela. */
class Venda extends Model
{
    use PertenceAConta;

    protected $table = 'vendas';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return [
            'data' => 'date',
            'subtotal' => 'decimal:2',
            'desconto' => 'decimal:2',
            'total' => 'decimal:2',
            'cancelada_em' => 'datetime',
        ];
    }

    /** A pessoa vendeu, atendeu, cancelou, recebeu, estornou, dispensou ou mexeu em pacote, compra, estoque ou despesa? */
    public static function temRegistroDe(User $u): bool
    {
        return static::where(fn ($query) => $query->where('criada_por', $u->id)->orWhere('cancelada_por', $u->id))->exists()
            || VendaItem::where('profissional_id', $u->id)->exists()
            || Recebimento::where(fn ($query) => $query->where('recebido_por', $u->id)->orWhere('estornado_por', $u->id))->exists()
            || Parcela::where('dispensada_por', $u->id)->exists()
            || PacientePacote::where('encerrado_por', $u->id)->exists()
            || SessaoConsumida::where(fn ($query) => $query->where('registrada_por', $u->id)->orWhere('estornada_por', $u->id)->orWhere('comissao->profissional_id', $u->id))->exists()
            || Compra::where(fn ($query) => $query->where('criada_por', $u->id)->orWhere('cancelada_por', $u->id))->exists()
            || EstoqueMovimento::where(fn ($query) => $query->where('registrado_por', $u->id)->orWhere('estornado_por', $u->id))->exists()
            || FechamentoComissao::where(fn ($query) => $query->where('profissional_id', $u->id)->orWhere('criado_por', $u->id)->orWhere('cancelado_por', $u->id))->exists()
            || Credencial::where(fn ($query) => $query->where('criada_por', $u->id)->orWhere('revogada_por', $u->id))->exists()
            || NotaFiscal::where(fn ($query) => $query->where('criada_por', $u->id)->orWhere('cancelada_por', $u->id))->exists()
            || NotaEvento::where('criado_por', $u->id)->exists()
            || Despesa::where(fn ($query) => $query->where('criada_por', $u->id)->orWhere('paga_por', $u->id)->orWhere('cancelada_por', $u->id))->exists();
    }

    public function scopeAtivas(Builder $query): Builder
    {
        return $query->whereNull('cancelada_em');
    }

    /** Ativas com alguma parcela a receber. */
    public function scopeEmAberto(Builder $query): Builder
    {
        return $query->whereNull('cancelada_em')->whereHas('parcelas', fn ($query) => $query->whereRaw(Parcela::SALDO_SQL.' > 0'));
    }

    /** Centavos que o paciente ainda deve nesta venda. */
    public function saldo(): int
    {
        return $this->cancelada_em ? 0 : (int) $this->parcelas->sum(fn (Parcela $p) => $p->saldo());
    }

    public function quitada(): bool
    {
        return ! $this->cancelada_em && $this->saldo() === 0;
    }

    /** @return array{string, string} texto e cor da situação */
    public function situacao(): array
    {
        return match (true) {
            $this->cancelada_em !== null => ['Cancelada', 'gray'],
            $this->saldo() === 0 && $this->parcelas->contains(fn (Parcela $p) => $p->dispensada_em !== null) => ['Encerrada com dispensa', 'gray'],
            $this->saldo() === 0 => ['Paga', 'success'],
            default => ['Falta '.Dinheiro::formatar($this->saldo()), 'warning'],
        };
    }

    public function itens(): HasMany
    {
        return $this->hasMany(VendaItem::class)->orderBy('id');
    }

    /** Saldos de sessões criados por esta venda. */
    public function pacotes(): HasMany
    {
        return $this->hasMany(PacientePacote::class)->orderBy('id');
    }

    public function parcelas(): HasMany
    {
        return $this->hasMany(Parcela::class)->orderBy('numero');
    }

    public function recebimentos(): HasManyThrough
    {
        return $this->hasManyThrough(Recebimento::class, Parcela::class)->orderBy('recebimentos.id');
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class)->withTrashed();
    }

    public function atendimento(): BelongsTo
    {
        return $this->belongsTo(Atendimento::class);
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
