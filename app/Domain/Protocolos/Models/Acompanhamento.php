<?php

namespace App\Domain\Protocolos\Models;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Protocolos\StatusAcompanhamento;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Paciente em um protocolo: ao iniciar, a agenda das etapas já nasce pronta. */
class Acompanhamento extends Model
{
    use PertenceAConta;

    protected $table = 'acompanhamentos';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return [
            'iniciado_em' => 'datetime',
            'status' => StatusAcompanhamento::class,
        ];
    }

    /**
     * Inicia o protocolo para o paciente e cria um atendimento agendado por etapa
     * (data = início + dias da etapa). A última etapa leva a recorrência do protocolo.
     */
    public static function iniciar(Paciente $paciente, Protocolo $protocolo, Carbon $inicio, ?int $profissionalId = null, ?string $observacoes = null): self
    {
        $etapas = $protocolo->etapas()->get();

        if ($etapas->isEmpty()) {
            throw new InvalidArgumentException('O protocolo não tem etapas.');
        }

        return DB::transaction(function () use ($paciente, $protocolo, $inicio, $profissionalId, $observacoes, $etapas) {
            $acomp = static::create([
                'paciente_id' => $paciente->id,
                'protocolo_id' => $protocolo->id,
                'profissional_id' => $profissionalId,
                'iniciado_em' => $inicio,
                'observacoes' => $observacoes,
            ]);

            $ultimoDia = $etapas->max('dias_apos_inicio');
            $ultimaId = $etapas->where('dias_apos_inicio', $ultimoDia)->last()->id;

            foreach ($etapas as $etapa) {
                Atendimento::create([
                    'paciente_id' => $paciente->id,
                    'procedimento_id' => $etapa->procedimento_id,
                    'profissional_id' => $profissionalId,
                    'acompanhamento_id' => $acomp->id,
                    'etapa' => $etapa->titulo,
                    'ultima_do_protocolo' => $etapa->id === $ultimaId,
                    'data_hora' => $inicio->copy()->addDays($etapa->dias_apos_inicio),
                    'observacoes' => $etapa->observacoes,
                ]);
            }

            return $acomp;
        });
    }

    /** Cancela o acompanhamento e as sessões ainda agendadas; o que já foi realizado permanece. */
    public function cancelar(): void
    {
        DB::transaction(function () {
            $this->atendimentos()->where('status', StatusAtendimento::Agendado->value)
                ->update(['status' => StatusAtendimento::Cancelado->value]);
            $this->update(['status' => StatusAcompanhamento::Cancelado]);
        });
    }

    /** Conclui quando não resta sessão agendada. Chamado a cada mudança de atendimento do protocolo. */
    public function atualizarStatus(): void
    {
        if ($this->status !== StatusAcompanhamento::Ativo) {
            return;
        }

        if (! $this->atendimentos()->where('status', StatusAtendimento::Agendado->value)->exists()) {
            $this->update(['status' => StatusAcompanhamento::Concluido]);
        }
    }

    /** @return array{feitas: int, total: int} */
    public function progresso(): array
    {
        $total = $this->atendimentos()->where('status', '!=', StatusAtendimento::Cancelado->value)->count();
        $feitas = $this->atendimentos()->where('status', StatusAtendimento::Realizado->value)->count();

        return ['feitas' => $feitas, 'total' => $total];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class)->withTrashed();
    }

    public function protocolo(): BelongsTo
    {
        return $this->belongsTo(Protocolo::class);
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profissional_id');
    }

    public function atendimentos(): HasMany
    {
        return $this->hasMany(Atendimento::class)->orderBy('data_hora');
    }
}
