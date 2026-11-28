<?php

namespace App\Domain\Exames\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Pacientes\Models\Paciente;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SolicitacaoExame extends Model
{
    use PertenceAConta;

    protected $table = 'solicitacoes_exame';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['solicitada_em' => 'date'];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class)->withTrashed();
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profissional_id');
    }

    public function exames(): BelongsToMany
    {
        return $this->belongsToMany(Exame::class, 'exame_solicitacao_exame', 'solicitacao_exame_id', 'exame_id');
    }

    public function resultados(): HasMany
    {
        return $this->hasMany(ResultadoExame::class, 'solicitacao_exame_id');
    }
}
