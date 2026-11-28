<?php

namespace App\Domain\Aplicacao\Models;

use App\Domain\Aplicacao\Diluicao;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\Concerns\PertenceAConta;
use App\Domain\Pacientes\Models\Paciente;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Mapa de aplicação: pontos marcados no rosto com as unidades de cada um, mais produto, lote e diluição. */
class MapaAplicacao extends Model
{
    use PertenceAConta, SoftDeletes;

    public const MAX_PONTOS = 60;

    protected $table = 'mapas_aplicacao';

    protected $guarded = ['id', 'conta_id', 'total_unidades'];

    protected function casts(): array
    {
        return [
            'aplicada_em' => 'date',
            'validade' => 'date',
            'pontos' => 'array',
            'frasco_unidades' => 'float',
            'diluente_ml' => 'float',
            'total_unidades' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $mapa) {
            $mapa->pontos = self::sanear($mapa->pontos ?? []);
            $mapa->total_unidades = collect($mapa->pontos)->sum('u');
        });
    }

    /** Aceita só pontos bem formados dentro do desenho, com unidades razoáveis. */
    public static function sanear(mixed $pontos): array
    {
        if (! is_array($pontos)) {
            return [];
        }

        return collect($pontos)->take(self::MAX_PONTOS)->map(function ($p, $i) {
            if (! is_array($p) || ! is_numeric($p['x'] ?? null) || ! is_numeric($p['y'] ?? null)) {
                return null;
            }

            return [
                'id' => (string) ($p['id'] ?? $i + 1),
                'x' => round(max(0, min(100, (float) $p['x'])), 1),
                'y' => round(max(0, min(120, (float) $p['y'])), 1),
                'u' => round(max(0, min(500, Diluicao::numero($p['u'] ?? 0))), 2),
                'nome' => mb_substr(trim((string) ($p['nome'] ?? '')), 0, 40),
            ];
        })->filter()->values()->all();
    }

    public function diluicao(): ?Diluicao
    {
        return Diluicao::tente($this->frasco_unidades, $this->diluente_ml);
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class)->withTrashed();
    }

    public function atendimento(): BelongsTo
    {
        return $this->belongsTo(Atendimento::class);
    }

    public function profissional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profissional_id');
    }
}
