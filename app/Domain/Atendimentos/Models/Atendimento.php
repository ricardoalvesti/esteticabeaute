<?php

namespace App\Domain\Atendimentos\Models;

use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Financeiro\Models\SessaoConsumida;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\PacoteFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Protocolos\Models\Acompanhamento;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Atendimento extends Model
{
    use PertenceAConta;

    protected $table = 'atendimentos';

    protected $guarded = ['id', 'conta_id'];

    protected $attributes = ['status' => 'agendado'];

    protected function casts(): array
    {
        return [
            'data_hora' => 'datetime',
            'retorno_previsto_em' => 'date',
            'status' => StatusAtendimento::class,
            'ultima_do_protocolo' => 'boolean',
        ];
    }

    /** O atendimento e a baixa do pacote gravam juntos, ou nenhum dos dois. */
    public function save(array $options = []): bool
    {
        return DB::transaction(fn () => parent::save($options));
    }

    public function delete(): ?bool
    {
        return DB::transaction(fn () => parent::delete());
    }

    protected static function booted(): void
    {
        // Ao realizar o atendimento, calcula o retorno de manutenção (a cada X meses do procedimento).
        static::saving(function (self $a) {
            $a->retorno_previsto_em = $a->calcularRetorno();
        });

        // Pacote de sessões: usa ou devolve conforme a situação. Fica aqui porque ela muda em muitas telas.
        static::created(function (self $a) {
            if ($a->status === StatusAtendimento::Realizado) {
                PacoteFluxo::conferir($a);
            }
        });
        static::updated(function (self $a) {
            if ($a->wasChanged(['status', 'procedimento_id', 'paciente_id'])) {
                PacoteFluxo::conferir($a);
            }

            if ($a->wasChanged('profissional_id')) {
                PacoteFluxo::acertarProfissional($a);
            }

            if ($a->wasChanged('data_hora')) {
                PacoteFluxo::acertarDia($a);
            }
        });
        static::deleting(fn (self $a) => PacoteFluxo::devolver($a));

        // Sessão de protocolo mudou: conclui o acompanhamento quando não resta nada agendado.
        static::saved(function (self $a) {
            if ($a->acompanhamento_id) {
                $a->acompanhamento?->atualizarStatus();
            }
        });
    }

    public function calcularRetorno(): ?Carbon
    {
        if ($this->status !== StatusAtendimento::Realizado) {
            return null;
        }

        // Sessão de protocolo: só a última gera retorno, pela recorrência do protocolo.
        if ($this->acompanhamento_id) {
            $meses = $this->ultima_do_protocolo ? $this->acompanhamento?->protocolo?->recorrencia_meses : null;

            return $meses ? $this->data_hora->copy()->addMonthsNoOverflow($meses)->startOfDay() : null;
        }

        $meses = $this->procedimento?->intervalo_manutencao_meses;

        return $meses ? $this->data_hora->copy()->addMonthsNoOverflow($meses)->startOfDay() : null;
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class)->withTrashed();
    }

    /** A cobrança deste atendimento, se houver (as canceladas não contam). */
    public function vendaAtiva(): HasOne
    {
        return $this->hasOne(Venda::class)->whereNull('cancelada_em');
    }

    /** A sessão de pacote usada neste atendimento, se houver. */
    public function sessao(): HasOne
    {
        return $this->hasOne(SessaoConsumida::class)->whereNull('estornada_em');
    }

    public function acompanhamento(): BelongsTo
    {
        return $this->belongsTo(Acompanhamento::class);
    }

    public function procedimento(): BelongsTo
    {
        return $this->belongsTo(Procedimento::class);
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profissional_id');
    }
}
