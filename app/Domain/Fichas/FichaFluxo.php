<?php

namespace App\Domain\Fichas;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Pacientes\Models\Paciente;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

    /** Retrato do que o paciente está lendo: se algo mudar, a assinatura é recusada. */
    public static function selo(Ficha $ficha): string
    {
        $copia = $ficha->copia_modelo;
        unset($copia['texto_aceito']);

        return hash('sha256', self::canonico([$ficha->id, $copia, $ficha->respostas, $ficha->opcao, $ficha->produto_informado]));
    }

    /** @return list<string> O que falta antes de o paciente assinar. */
    public static function pendencias(Ficha $ficha): array
    {
        $faltam = collect($ficha->copia_modelo['perguntas'] ?? [])
            ->filter(fn ($p) => $p['tipo'] === 'sim_nao' && ! isset($ficha->respostas[$p['id']]))->count();
        $pendencias = [];

        if ($faltam > 0) {
            $pendencias[] = $faltam === 1 ? 'Falta responder 1 das perguntas da anamnese.' : "Faltam responder {$faltam} perguntas da anamnese.";
        }

        if (! empty($ficha->copia_modelo['opcoes']) && $ficha->opcao === null) {
            $pendencias[] = 'Falta escolher a substância.';
        }

        return $pendencias;
    }

    public static function assinar(Ficha $ficha, string $selo, array $aceites, string $dataUrl, User $conduzidaPor, ?string $ip, ?string $aparelho): Ficha
    {
        return DB::transaction(function () use ($ficha, $selo, $aceites, $dataUrl, $conduzidaPor, $ip, $aparelho) {
            $atual = Ficha::query()->lockForUpdate()->findOrFail($ficha->id);

            if (! $atual->rascunho()) {
                throw new FichaTravada('Esta ficha já foi assinada.');
            }

            if (! hash_equals(self::selo($atual), $selo)) {
                throw new FichaInvalida('A ficha mudou enquanto a tela estava aberta. Leia de novo antes de assinar.');
            }

            if ($pendencias = self::pendencias($atual)) {
                throw new FichaInvalida(implode(' ', $pendencias));
            }

            if (empty($aceites['termo'])) {
                throw new FichaInvalida('Marque que leu, entendeu e autoriza o procedimento.');
            }

            if (empty($aceites['cuidados'])) {
                throw new FichaInvalida('Marque que está ciente dos cuidados antes e depois.');
            }

            $aceites = ['termo' => true, 'cuidados' => true, 'imagem' => ! empty($aceites['imagem'])];
            $textos = TermoRenderizado::de($atual);
            $quando = now()->startOfSecond();
            $caminho = AssinaturaImagem::salvar($dataUrl, $atual->conta_id);

            $atual->update([
                'status' => StatusFicha::Assinada,
                'copia_modelo' => $atual->copia_modelo + ['texto_aceito' => $textos],
                'aceites' => $aceites,
                'assinatura_paciente_path' => $caminho,
                'assinada_em' => $quando,
                'assinada_conduzida_por' => $conduzidaPor->id,
                'hash' => hash('sha256', self::canonico([$selo, $textos, $aceites, $quando->toIso8601String(), hash('sha256', (string) Storage::disk('docs')->get($caminho))])),
                'ip' => $ip,
                'aparelho' => $aparelho === null ? null : mb_substr($aparelho, 0, 255),
            ]);

            self::registrar($atual, $conduzidaPor, 'assinada');

            return $atual;
        });
    }

    /** O paciente desiste antes do procedimento: nada é apagado. */
    public static function revogar(Ficha $ficha, string $dataUrl, ?string $motivo, User $por): Ficha
    {
        return DB::transaction(function () use ($ficha, $dataUrl, $motivo, $por) {
            $atual = Ficha::query()->lockForUpdate()->findOrFail($ficha->id);

            if ($atual->status !== StatusFicha::Assinada) {
                throw new FichaTravada('Só dá para revogar uma ficha assinada e ainda não finalizada.');
            }

            $atual->update([
                'status' => StatusFicha::Revogada,
                'revogada_em' => now(),
                'revogacao_motivo' => self::texto($motivo, 500),
                'revogacao_assinatura_path' => AssinaturaImagem::salvar($dataUrl, $atual->conta_id),
            ]);

            self::registrar($atual, $por, 'revogada');

            return $atual;
        });
    }

    /** Para corrigir uma ficha assinada: rascunho novo, com o modelo atual, que pede nova assinatura. */
    public static function novaVersao(Ficha $ficha, User $por): Ficha
    {
        return DB::transaction(function () use ($ficha, $por) {
            $antiga = Ficha::query()->lockForUpdate()->findOrFail($ficha->id);

            if (! in_array($antiga->status, [StatusFicha::Assinada, StatusFicha::Revogada], true)) {
                throw new FichaTravada('Só dá para fazer nova versão de ficha assinada ou revogada.');
            }

            if ($antiga->status === StatusFicha::Assinada && $antiga->mapas()->exists()) {
                throw new FichaInvalida('Esta ficha já tem aplicação registrada. Crie uma ficha nova.');
            }

            if (! $antiga->modelo) {
                throw new FichaInvalida('O modelo desta ficha não existe mais. Crie uma ficha nova.');
            }

            $nova = self::criar($antiga->paciente, $antiga->modelo, $antiga->atendimento, $por);
            self::salvarRespostas($nova, $antiga->respostas ?? [], $antiga->opcao, $antiga->produto_informado);
            $nova->update(['versao_anterior_id' => $antiga->id]);

            if ($antiga->status === StatusFicha::Assinada) {
                $antiga->update(['status' => StatusFicha::Substituida]);
            }

            self::registrar($antiga, $por, 'nova versão');

            return $nova;
        });
    }

    /** Log de atividades: só quem, quando e qual ficha. Nunca respostas de saúde. */
    private static function registrar(Ficha $ficha, User $por, string $o_que): void
    {
        activity('fichas')->performedOn($ficha)->causedBy($por)->withProperties(['conta_id' => $ficha->conta_id])->log($o_que);
    }

    private static function canonico(mixed $dados): string
    {
        $ordenar = function (mixed $v) use (&$ordenar) {
            if (! is_array($v)) {
                return $v;
            }

            ksort($v);

            return array_map($ordenar, $v);
        };

        return (string) json_encode($ordenar($dados), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function texto(mixed $v, int $max): ?string
    {
        $t = mb_substr(trim(is_scalar($v) ? (string) $v : ''), 0, $max);

        return $t === '' ? null : $t;
    }
}
