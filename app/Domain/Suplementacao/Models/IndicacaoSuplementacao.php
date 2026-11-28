<?php

namespace App\Domain\Suplementacao\Models;

use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Pacientes\Models\Paciente;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class IndicacaoSuplementacao extends Model
{
    use PertenceAConta;

    protected $table = 'indicacoes_suplementacao';

    protected $guarded = ['id', 'conta_id'];

    protected function casts(): array
    {
        return ['indicada_em' => 'date'];
    }

    /** Suplementos que a clínica associou aos sintomas informados (ids únicos, só ativos e da clínica ativa). */
    public static function sugestoesPara(array $sintomaIds): array
    {
        if ($sintomaIds === []) {
            return [];
        }

        $permitidos = Sintoma::whereIn('id', $sintomaIds)->pluck('id');

        return DB::table('sintoma_suplemento')
            ->whereIn('sintoma_id', $permitidos)
            ->pluck('suplemento_id')
            ->unique()
            ->pipe(fn ($ids) => Suplemento::whereIn('id', $ids)->where('ativo', true)->orderBy('nome')->pluck('id')->all());
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class)->withTrashed();
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profissional_id');
    }

    public function sintomas(): BelongsToMany
    {
        return $this->belongsToMany(Sintoma::class, 'indicacao_sintoma', 'indicacao_suplementacao_id', 'sintoma_id');
    }

    public function itens(): HasMany
    {
        return $this->hasMany(IndicacaoItem::class, 'indicacao_suplementacao_id');
    }
}
