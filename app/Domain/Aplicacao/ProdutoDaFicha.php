<?php

namespace App\Domain\Aplicacao;

use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Fichas\TipoPlano;
use App\Support\Fuso;
use Illuminate\Support\Carbon;

/** Produto, lote e validade da última ficha válida do paciente, para o mapa de aplicação avulso. */
class ProdutoDaFicha
{
    /**
     * Só vale ficha assinada ou finalizada, registrada na mesma unidade do mapa.
     * O que foi anotado na aplicação vale mais que o informado na anamnese.
     *
     * @return array{data: ?\Carbon\CarbonInterface, produto: ?string, lote: ?string, validade: ?string}|null
     */
    public static function ultimo(?int $pacienteId, string $unidade): ?array
    {
        if (! $pacienteId) {
            return null;
        }

        $tipo = $unidade === 'mL' ? TipoPlano::Volume : TipoPlano::Unidades;

        $fichas = Ficha::query()->where('paciente_id', $pacienteId)
            ->whereIn('status', [StatusFicha::Assinada, StatusFicha::Finalizada])
            ->latest('assinada_em')->latest('id')->get();

        foreach ($fichas as $ficha) {
            if ($ficha->tipoPlano() !== $tipo) {
                continue;
            }

            $mapa = $ficha->mapas()->latest('aplicada_em')->latest('id')->first();
            $informado = $ficha->produto_informado ?? [];

            $dados = [
                'produto' => ($mapa?->produto ?: ($informado['nome'] ?? null)) ?: null,
                'lote' => ($mapa?->lote ?: ($informado['lote'] ?? null)) ?: null,
                'validade' => $mapa?->validade?->format('Y-m-d') ?? self::validade($informado['validade'] ?? null),
            ];

            if (array_filter($dados)) {
                return ['data' => $mapa?->aplicada_em ?? Fuso::local($ficha->assinada_em)] + $dados;
            }
        }

        return null;
    }

    /** "08/2027" vira o último dia do mês; "31/08/2027" é a própria data. */
    public static function validade(?string $texto): ?string
    {
        if (preg_match('#^(\d{2})/(\d{4})$#', (string) $texto, $m) && checkdate((int) $m[1], 1, (int) $m[2])) {
            return Carbon::create((int) $m[2], (int) $m[1], 1)->endOfMonth()->format('Y-m-d');
        }

        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', (string) $texto, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        return null;
    }
}
