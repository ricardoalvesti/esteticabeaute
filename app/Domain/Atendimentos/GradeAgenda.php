<?php

namespace App\Domain\Atendimentos;

/** Contas simples da grade da agenda (sem banco): faixas para atendimentos que se sobrepõem e janela de horas visível. */
class GradeAgenda
{
    /**
     * Distribui lado a lado os itens que se sobrepõem.
     *
     * @param  list<array{id: int, ini: int, fim: int}>  $itens  minutos desde 00:00
     * @return array<int, array{faixa: int, faixas: int}>  por id
     */
    public static function faixas(array $itens): array
    {
        usort($itens, fn ($a, $b) => [$a['ini'], $a['fim']] <=> [$b['ini'], $b['fim']]);

        $resultado = [];
        $grupo = [];
        $fimDoGrupo = -1;
        $faixas = [];

        $fechar = function () use (&$grupo, &$faixas, &$resultado): void {
            foreach ($grupo as $id => $faixa) {
                $resultado[$id] = ['faixa' => $faixa, 'faixas' => max(1, count($faixas))];
            }
            $grupo = [];
            $faixas = [];
        };

        foreach ($itens as $i) {
            if ($i['ini'] >= $fimDoGrupo && $grupo !== []) {
                $fechar();
            }

            $escolhida = null;

            foreach ($faixas as $k => $fim) {
                if ($fim <= $i['ini']) {
                    $escolhida = $k;
                    break;
                }
            }

            $escolhida ??= count($faixas);
            $faixas[$escolhida] = $i['fim'];
            $grupo[$i['id']] = $escolhida;
            $fimDoGrupo = max($fimDoGrupo, $i['fim']);
        }

        $fechar();

        return $resultado;
    }

    /**
     * Janela de horas exibida: a da clínica, ampliada se houver atendimento fora dela (nada fica escondido).
     *
     * @param  list<array{ini: int, fim: int}>  $itens
     * @return array{0: int, 1: int}  hora inicial e hora final (exclusiva)
     */
    public static function janela(int $horaInicio, int $horaFim, array $itens): array
    {
        $inicio = max(0, min($horaInicio, 23));
        $fim = max($inicio + 1, min($horaFim, 24));

        foreach ($itens as $i) {
            $inicio = min($inicio, intdiv($i['ini'], 60));
            $fim = max($fim, min(24, (int) ceil($i['fim'] / 60)));
        }

        return [$inicio, $fim];
    }
}
