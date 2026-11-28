<?php

namespace App\Domain\Exames\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Pacientes\Models\Paciente;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResultadoExame extends Model
{
    use PertenceAConta;

    protected $table = 'resultados_exame';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['coletado_em' => 'date'];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class)->withTrashed();
    }

    public function exame(): BelongsTo
    {
        return $this->belongsTo(Exame::class);
    }

    public function solicitacao(): BelongsTo
    {
        return $this->belongsTo(SolicitacaoExame::class, 'solicitacao_exame_id');
    }
}
