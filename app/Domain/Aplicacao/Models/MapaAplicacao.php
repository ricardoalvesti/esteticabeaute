<?php

namespace App\Domain\Aplicacao\Models;

use App\Domain\Aplicacao\Diluicao;
use App\Domain\Aplicacao\RostoAnatomico;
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
            'rastreio' => 'array',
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
            $mapa->sexo = $mapa->sexo === 'm' ? 'm' : 'f';
            $mapa->rastreio = self::sanearRastreio($mapa->rastreio);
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

            $x = (float) $p['x'];
            $y = (float) $p['y'];
            $v = $p['v'] ?? null;

            // Mapa antigo (sem vista): desenho único de 100 x 120, agora vista de frente em 200 x 262.
            if (! array_key_exists($v ?? '', RostoAnatomico::VISTAS)) {
                $v = 'f';
                $x *= 2;
                $y *= 2.18;
            }

            $x = round(max(0, min(RostoAnatomico::LARGURA, $x)), 1);
            $y = round(max(0, min(RostoAnatomico::ALTURA, $y)), 1);
            $r = (int) ($p['r'] ?? 0);

            return [
                'id' => (string) ($p['id'] ?? $i + 1),
                'v' => $v,
                'x' => $x,
                'y' => $y,
                'r' => isset(RostoAnatomico::REGIOES[$r]) ? $r : RostoAnatomico::regiaoMaisProxima($v, $x, $y),
                'u' => round(max(0, min(500, Diluicao::numero($p['u'] ?? 0))), 2),
                'nome' => mb_substr(trim((string) ($p['nome'] ?? '')), 0, 40),
            ];
        })->filter()->values()->all();
    }

    /** Etiquetas (até 3 produtos com lote e validade) e agulha/cânula por região. */
    public static function sanearRastreio(mixed $r): array
    {
        $r = is_array($r) ? $r : [];
        $texto = fn ($v, int $max) => mb_substr(trim((string) $v), 0, $max);

        $etiquetas = collect($r['etiquetas'] ?? [])->filter(fn ($e) => is_array($e))->take(3)->map(fn ($e) => [
            'produto' => $texto($e['produto'] ?? '', 80),
            'lote' => $texto($e['lote'] ?? '', 40),
            'validade' => $texto($e['validade'] ?? '', 7),
        ])->values()->all();

        $instr = collect(is_array($r['instr'] ?? null) ? $r['instr'] : [])
            ->filter(fn ($v, $k) => isset(RostoAnatomico::REGIOES[(int) $k]) && in_array($v, ['A', 'C'], true))
            ->mapWithKeys(fn ($v, $k) => [(int) $k => $v])->all();

        return ['etiquetas' => $etiquetas, 'instr' => $instr];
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
