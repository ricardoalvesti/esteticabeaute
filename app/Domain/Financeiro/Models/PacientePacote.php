<?php

namespace App\Domain\Financeiro\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Financeiro\SituacaoPacote;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Support\Fuso;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Sessões que o paciente comprou de um procedimento. Fotografia da venda; grava-se só por PacoteFluxo. */
class PacientePacote extends Model
{
    use PertenceAConta;

    protected $table = 'pacientes_pacotes';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['sessoes' => 'integer', 'preco_avulso' => 'decimal:2', 'vence_em' => 'date', 'encerrado_em' => 'datetime'];
    }

    /** Com sessões a usar, mesmo vencido (dá para prorrogar). */
    public function scopeComSaldo(Builder $query): Builder
    {
        return $query->whereNull('encerrado_em')
            ->whereHas('venda', fn ($query) => $query->whereNull('cancelada_em'))
            ->whereRaw('pacientes_pacotes.sessoes > (select count(*) from sessoes_consumidas s where s.paciente_pacote_id = pacientes_pacotes.id and s.estornada_em is null)');
    }

    /** Usa a contagem de `withCount('usosAtivos')`, se veio com a consulta. */
    public function usadas(): int
    {
        return (int) ($this->usos_ativos_count ?? $this->usosAtivos()->count());
    }

    public function restantes(): int
    {
        return max(0, $this->sessoes - $this->usadas());
    }

    /** O dia do vencimento ainda vale. */
    public function vencidoEm(\DateTimeInterface $dia): bool
    {
        return $this->vence_em !== null && $this->vence_em->toDateString() < $dia->format('Y-m-d');
    }

    public function situacao(): SituacaoPacote
    {
        return match (true) {
            $this->venda->cancelada_em !== null => SituacaoPacote::Cancelado,
            $this->encerrado_em !== null => SituacaoPacote::Encerrado,
            $this->restantes() === 0 => SituacaoPacote::Concluido,
            $this->vencidoEm(Fuso::hoje()) => SituacaoPacote::Vencido,
            default => SituacaoPacote::Ativo,
        };
    }

    public function venda(): BelongsTo
    {
        return $this->belongsTo(Venda::class);
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class)->withTrashed();
    }

    public function procedimento(): BelongsTo
    {
        return $this->belongsTo(Procedimento::class);
    }

    public function usos(): HasMany
    {
        return $this->hasMany(SessaoConsumida::class)->orderBy('id');
    }

    public function usosAtivos(): HasMany
    {
        return $this->hasMany(SessaoConsumida::class)->whereNull('estornada_em');
    }
}
