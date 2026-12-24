<?php

namespace App\Domain\Relatorios\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Quem baixou qual relatório, e quando. Sem nome de paciente nem o texto da busca. */
class RelatorioBaixado extends Model
{
    use PertenceAConta;

    protected $table = 'relatorios_baixados';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['de' => 'date', 'ate' => 'date', 'linhas' => 'integer', 'so_iniciais' => 'boolean'];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
