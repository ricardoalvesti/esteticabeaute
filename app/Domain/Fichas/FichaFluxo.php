<?php

namespace App\Domain\Fichas;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Pacientes\Models\Paciente;
use App\Models\User;

/** As mudanças de situação de uma ficha. Toda tela passa por aqui. */
class FichaFluxo
{
    public const MAX_TEXTO = 1000;

    public static function criar(Paciente $paciente, FichaModelo $modelo, ?Atendimento $atendimento, User $por): Ficha
    {
        $copia = $modelo->copia();
        $respostas = [];

        foreach ($copia['perguntas'] as $p) {
            $valor = match ($p['origem'] ?? null) {
                'alergias' => $paciente->alergias,
                'medicamentos' => $paciente->medicamentos,
                default => null,
            };

            if (filled($valor)) {
                $respostas[$p['id']] = ['v' => mb_substr((string) $valor, 0, self::MAX_TEXTO), 'detalhe' => null];
            }
        }

        return Ficha::create([
            'paciente_id' => $paciente->id,
            'atendimento_id' => $atendimento?->id,
            'ficha_modelo_id' => $modelo->id,
            'profissional_id' => $atendimento?->profissional_id ?? (PermissoesFicha::aplica($por) ? $por->id : null),
            'criada_por' => $por->id,
            'copia_modelo' => $copia,
            'respostas' => $respostas,
            'alertas' => Alertas::calcular($copia['perguntas'], $respostas, $paciente),
        ]);
    }

    /** Salva o rascunho: descarta o que não pertence ao modelo e recalcula os alertas. */
    public static function salvarRespostas(Ficha $ficha, array $respostas, ?string $opcao, ?array $produto): Ficha
    {
        if (! $ficha->rascunho()) {
            throw new FichaTravada;
        }

        $perguntas = $ficha->copia_modelo['perguntas'] ?? [];
        $limpas = [];

        foreach ($perguntas as $p) {
            $r = $respostas[$p['id']] ?? null;
            $v = is_array($r) ? ($r['v'] ?? null) : null;

            if (! is_string($v) || trim($v) === '') {
                continue;
            }

            if ($p['tipo'] === 'sim_nao') {
                if (! in_array($v, ['sim', 'nao', 'nao_sei'], true)) {
                    continue;
                }

                $detalhe = $v === 'sim' ? self::texto($r['detalhe'] ?? null, 300) : null;
                $limpas[$p['id']] = ['v' => $v, 'detalhe' => $detalhe];

                continue;
            }

            $limpas[$p['id']] = ['v' => self::texto($v, self::MAX_TEXTO), 'detalhe' => null];
        }

        $opcoes = array_column($ficha->copia_modelo['opcoes'] ?? [], 'nome');
        $produto = [
            'nome' => self::texto($produto['nome'] ?? null, 120),
            'lote' => self::texto($produto['lote'] ?? null, 60),
            'validade' => self::texto($produto['validade'] ?? null, 10),
        ];

        $ficha->update([
            'respostas' => $limpas,
            'opcao' => in_array($opcao, $opcoes, true) ? $opcao : null,
            'produto_informado' => array_filter($produto) === [] ? null : $produto,
            'alertas' => Alertas::calcular($perguntas, $limpas, $ficha->paciente),
        ]);

        return $ficha;
    }

    private static function texto(mixed $v, int $max): ?string
    {
        $t = mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $max);

        return $t === '' ? null : $t;
    }
}
