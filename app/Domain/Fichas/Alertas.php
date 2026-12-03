<?php

namespace App\Domain\Fichas;

use App\Domain\Pacientes\Models\Paciente;

/** Pontos da anamnese que o profissional precisa ver. Avisam, nunca bloqueiam. */
class Alertas
{
    /**
     * @param  list<array<string, mixed>>  $perguntas
     * @param  array<string, array{v?: ?string, detalhe?: ?string}>  $respostas
     * @return list<string>
     */
    public static function calcular(array $perguntas, array $respostas, Paciente $paciente): array
    {
        $alertas = [];
        $idade = $paciente->idade();

        if ($idade === null) {
            $alertas[] = 'Data de nascimento não informada: confira a idade.';
        } elseif ($idade < 18) {
            $alertas[] = 'Menor de 18 anos.';
        }

        foreach ($perguntas as $p) {
            if (empty($p['alerta']) || ($p['tipo'] ?? '') !== 'sim_nao') {
                continue;
            }

            $r = $respostas[$p['id']] ?? [];
            $detalhe = trim((string) ($r['detalhe'] ?? ''));

            if (($r['v'] ?? null) === 'sim') {
                $alertas[] = $p['texto'].' Sim'.($detalhe === '' ? '' : ' — '.$detalhe);
            } elseif (($r['v'] ?? null) === 'nao_sei') {
                $alertas[] = 'Confirmar: '.$p['texto'];
            }
        }

        return $alertas;
    }
}
