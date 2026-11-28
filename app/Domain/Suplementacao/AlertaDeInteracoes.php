<?php

namespace App\Domain\Suplementacao;

use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Suplementacao\Models\Suplemento;
use Illuminate\Support\Str;

/**
 * Cruza os suplementos indicados com alergias e medicamentos do paciente.
 * As palavras de atenção e o recado são da clínica (por suplemento); o sistema só avisa, nunca bloqueia:
 * a decisão é do profissional responsável.
 */
class AlertaDeInteracoes
{
    /**
     * @param  array<int|string>  $suplementoIds
     * @return list<array{suplemento: string, termos: list<string>, aviso: ?string, origem: string}>
     */
    public static function para(?int $pacienteId, array $suplementoIds): array
    {
        $suplementoIds = array_values(array_filter($suplementoIds));

        if (! $pacienteId || $suplementoIds === []) {
            return [];
        }

        $paciente = Paciente::find($pacienteId);

        if (! $paciente) {
            return [];
        }

        $fontes = [
            'alergia' => self::normalizar((string) $paciente->alergias),
            'medicamento' => self::normalizar((string) $paciente->medicamentos),
        ];

        $alertas = [];

        foreach (Suplemento::whereIn('id', $suplementoIds)->whereNotNull('termos_alerta')->orderBy('nome')->get() as $suplemento) {
            foreach ($fontes as $origem => $texto) {
                if ($texto === '') {
                    continue;
                }

                $achados = collect(self::termos($suplemento->termos_alerta))
                    ->filter(fn (string $termo) => str_contains($texto, self::normalizar($termo)))
                    ->values()->all();

                if ($achados !== []) {
                    $alertas[] = ['suplemento' => $suplemento->nome, 'termos' => $achados, 'aviso' => $suplemento->aviso_alerta, 'origem' => $origem];
                }
            }
        }

        return $alertas;
    }

    /** Palavras separadas por vírgula, ponto e vírgula ou quebra de linha; ignora as muito curtas. */
    public static function termos(?string $bruto): array
    {
        return collect(preg_split('/[,;\n]+/u', (string) $bruto))
            ->map(fn ($t) => trim($t))
            ->filter(fn ($t) => mb_strlen(self::normalizar($t)) >= 3)
            ->unique()->values()->all();
    }

    public static function normalizar(string $texto): string
    {
        return trim(preg_replace('/[^a-z0-9 ]+/', ' ', Str::ascii(mb_strtolower($texto))));
    }

    /** Texto curto para mostrar na tela. */
    public static function descrever(array $alertas): string
    {
        return collect($alertas)->map(function (array $a) {
            $base = "{$a['suplemento']}: ".($a['origem'] === 'alergia' ? 'alergia' : 'medicamento em uso').' ('.implode(', ', $a['termos']).')';

            return $a['aviso'] ? "{$base} — {$a['aviso']}" : $base;
        })->implode("\n");
    }
}
