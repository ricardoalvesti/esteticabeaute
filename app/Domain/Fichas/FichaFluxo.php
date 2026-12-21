<?php

namespace App\Domain\Fichas;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Pacientes\Models\Paciente;
use App\Models\User;
use App\Support\Fuso;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** As mudanças de situação de uma ficha. Toda tela passa por aqui. */
class FichaFluxo
{
    public const MAX_TEXTO = 1000;

    /** Última ficha assinada (ou finalizada) do paciente com este modelo: base para reaproveitar a anamnese. */
    public static function ultimaAnamnese(Paciente $paciente, FichaModelo $modelo): ?Ficha
    {
        return Ficha::query()->where('paciente_id', $paciente->id)->where('ficha_modelo_id', $modelo->id)
            ->whereIn('status', [StatusFicha::Assinada, StatusFicha::Finalizada, StatusFicha::Substituida])
            ->latest('assinada_em')->latest('id')->first();
    }

    /** Com $base, a ficha nova já vem com as respostas dela (só das perguntas que o modelo ainda tem); o paciente revisa e assina de novo. */
    public static function criar(Paciente $paciente, FichaModelo $modelo, ?Atendimento $atendimento, User $por, ?Ficha $base = null): Ficha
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

        $ficha = Ficha::create([
            'paciente_id' => $paciente->id,
            'atendimento_id' => $atendimento?->id,
            'ficha_modelo_id' => $modelo->id,
            'profissional_id' => $atendimento?->profissional_id ?? (PermissoesFicha::aplica($por) ? $por->id : null),
            'criada_por' => $por->id,
            'copia_modelo' => $copia,
            'respostas' => $respostas,
            'alertas' => Alertas::calcular($copia['perguntas'], $respostas, $paciente),
        ]);

        if ($base && (int) $base->paciente_id === (int) $paciente->id) {
            self::salvarRespostas($ficha, ($base->respostas ?? []) + $respostas, $base->opcao, null);
            self::registrar($ficha, $por, 'anamnese reaproveitada da ficha '.$base->id);
        }

        return $ficha;
    }

    /** Salva o rascunho: descarta o que não pertence ao modelo e recalcula os alertas. */
    public static function salvarRespostas(Ficha $ficha, array $respostas, ?string $opcao, ?array $produto): Ficha
    {
        // Relê a ficha com trava: uma assinatura feita agora há pouco não pode ser sobrescrita.
        return DB::transaction(function () use ($ficha, $respostas, $opcao, $produto) {
            $atual = Ficha::query()->lockForUpdate()->findOrFail($ficha->id);

            if (! $atual->rascunho()) {
                throw new FichaTravada;
            }

            self::gravarRascunho($atual, $respostas, $opcao, $produto);
            $ficha->setRawAttributes($atual->getAttributes(), true);

            return $ficha;
        });
    }

    private static function gravarRascunho(Ficha $ficha, array $respostas, ?string $opcao, ?array $produto): void
    {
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
                'assinada_conduzida_nome' => $conduzidaPor->name,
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

            if (! $atual->temRevogacao()) {
                throw new FichaInvalida('Este modelo de ficha não tem termo de revogação.');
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
            $nova->update(['versao_anterior_id' => $antiga->id, 'usa_mapa' => $antiga->usa_mapa, 'mapa_unidade' => $antiga->mapa_unidade]);

            if ($antiga->status === StatusFicha::Assinada) {
                $antiga->update(['status' => StatusFicha::Substituida]);
            }

            self::registrar($antiga, $por, 'nova versão');

            return $nova;
        });
    }

    /** Esconde a ficha das telas; o registro, as assinaturas e os mapas são preservados. */
    public static function excluir(Ficha $ficha, User $por): void
    {
        DB::transaction(function () use ($ficha, $por) {
            $atual = Ficha::query()->lockForUpdate()->findOrFail($ficha->id);

            if (! in_array($atual->status, [StatusFicha::Rascunho, StatusFicha::Revogada], true)) {
                throw new FichaTravada('Só ficha em rascunho ou revogada pode ser excluída.');
            }

            if (! PermissoesFicha::exclui($por, $atual)) {
                throw new FichaInvalida('Você não tem permissão para excluir esta ficha.');
            }

            $atual->delete();
            self::registrar($atual, $por, 'excluída');
        });
    }

    public const MAX_SESSOES = 20;

    /** Cria ou atualiza o plano de tratamento: um mapa por ficha, ou um por sessão. */
    public static function registrarAplicacao(Ficha $ficha, array $dados, User $por, ?int $sessao = null): MapaAplicacao
    {
        self::exigirQuemAplica($por);

        return DB::transaction(function () use ($ficha, $dados, $por, $sessao) {
            $atual = Ficha::query()->lockForUpdate()->findOrFail($ficha->id);

            if ($atual->status !== StatusFicha::Assinada) {
                throw new FichaTravada('A aplicação só pode ser registrada em ficha assinada e ainda não finalizada.');
            }

            $tipo = $atual->tipoPlano();

            if ($tipo === TipoPlano::Nenhum) {
                throw new FichaInvalida('Esta ficha não tem plano de tratamento.');
            }

            if ($tipo === TipoPlano::Sessoes ? ($sessao === null || $sessao < 1 || $sessao > self::MAX_SESSOES) : $sessao !== null) {
                throw new FichaInvalida('Escolha a sessão.');
            }

            $mapa = $atual->mapas()->where('sessao', $sessao)->first() ?? new MapaAplicacao([
                'ficha_id' => $atual->id,
                'paciente_id' => $atual->paciente_id,
                'atendimento_id' => $atual->atendimento_id,
                'profissional_id' => $por->id,
                'sessao' => $sessao,
            ]);

            if (! $mapa->exists) {
                $mapa->desenho = ($atual->copia_modelo['mapa_fundo'] ?? 'clinica') === 'vetor' ? 'vetor' : 'foto';
            }

            $copia = $atual->copia_modelo;
            $campos = ['aplicada_em', 'produto', 'lote', 'validade', 'frasco_unidades', 'diluente_ml', 'pontos', 'sexo', 'rastreio', 'observacoes'];
            $campos = array_merge($campos, array_keys(array_filter([
                'foto_fundo_path' => ($copia['mapa_fundo'] ?? null) === 'paciente',
                'tracos' => ! empty($copia['permite_desenho']),
                'fotos' => ! empty($copia['permite_fotos']),
            ])));

            // Sem mapa na ficha, nada do rosto é gravado.
            if (! $atual->usaMapa()) {
                $campos = array_diff($campos, ['pontos', 'tracos', 'foto_fundo_path']);
            }

            $mapa->fill(Arr::only($dados, $campos));
            $mapa->unidade = $tipo->unidade();
            $mapa->conjunto_regioes = $atual->copia_modelo['conjunto_regioes'] ?? 'padrao';
            $mapa->pontos ??= [];
            // Região de cada ponto já resolvida, para marcar o instrumento fixo do modelo.
            $pontos = MapaAplicacao::sanear($mapa->pontos, $mapa->desenho === 'vetor' ? ($mapa->conjunto_regioes === 'toxina' ? 'toxina' : 'padrao') : 'foto', $mapa->sexo === 'm' ? 'm' : 'f');
            $mapa->rastreio = self::instrumentoDoModelo($atual->copia_modelo, $pontos, (array) ($mapa->rastreio ?? []));
            $mapa->aplicada_em ??= Fuso::hoje();
            $mapa->save();

            if ($atual->profissional_id === null) {
                $atual->update(['profissional_id' => $por->id]);
            }

            return $mapa;
        });
    }

    /** Liga o mapa só nesta ficha; o modelo e o que o paciente assinou não mudam. */
    public static function adicionarMapa(Ficha $ficha, User $por, ?string $unidade = null): Ficha
    {
        return self::ajustarMapa($ficha, $por, 'mapa adicionado', function (Ficha $atual) use ($unidade) {
            $semPlano = $atual->tipoPlanoDoModelo() === TipoPlano::Nenhum;

            if ($semPlano && ! in_array($unidade, ['U', 'mL'], true)) {
                throw new FichaInvalida('Escolha a unidade do mapa: U ou mL.');
            }

            return ['usa_mapa' => true, 'mapa_unidade' => $semPlano ? $unidade : null];
        });
    }

    /** Desliga o mapa enquanto não há nada marcado, para não perder registro. */
    public static function removerMapa(Ficha $ficha, User $por): Ficha
    {
        return self::ajustarMapa($ficha, $por, 'mapa removido', function (Ficha $atual) {
            $mapas = $atual->mapas()->get();

            if ($mapas->contains(fn (MapaAplicacao $m) => ! empty($m->pontos) || ! empty($m->tracos))) {
                throw new FichaInvalida('Para remover o mapa, apague antes os pontos e o desenho.');
            }

            if ($atual->tipoPlanoDoModelo() === TipoPlano::Nenhum && $mapas->isNotEmpty()) {
                throw new FichaInvalida('Esta ficha já tem aplicação salva, então o mapa fica.');
            }

            return ['usa_mapa' => false, 'mapa_unidade' => null];
        });
    }

    private static function ajustarMapa(Ficha $ficha, User $por, string $o_que, callable $campos): Ficha
    {
        self::exigirQuemAplica($por);

        return DB::transaction(function () use ($ficha, $por, $o_que, $campos) {
            $atual = Ficha::query()->lockForUpdate()->findOrFail($ficha->id);

            if (! in_array($atual->status, [StatusFicha::Rascunho, StatusFicha::Assinada], true)) {
                throw new FichaTravada('Só dá para mudar o mapa antes de finalizar a ficha.');
            }

            $atual->update($campos($atual));
            self::registrar($atual, $por, $o_que);

            return $atual;
        });
    }

    /** Guarda uma imagem do mapa (foto do rosto ou do procedimento) na pasta da ficha e devolve o caminho. */
    public static function guardarImagemMapa(Ficha $ficha, string $bytes, User $por): string
    {
        self::exigirQuemAplica($por);

        if ($ficha->status !== StatusFicha::Assinada) {
            throw new FichaTravada('A aplicação só pode ser registrada em ficha assinada e ainda não finalizada.');
        }

        $caminho = 'mapas/'.$ficha->conta_id.'/'.$ficha->id.'/'.str()->random(40).'.jpg';
        Storage::disk('docs')->put($caminho, EtiquetaImagem::preparar($bytes));

        return $caminho;
    }

    /** Modelo com agulha ou cânula fixa: toda região com ponto recebe esse instrumento. */
    public static function instrumentoDoModelo(array $copia, array $pontos, array $rastreio): array
    {
        $letra = match ($copia['instrumento'] ?? 'ambos') { 'agulha' => 'A', 'canula' => 'C', default => null };

        if ($letra === null) {
            return $rastreio;
        }

        $rastreio['instr'] = collect($pontos)->pluck('r')->filter()->unique()->mapWithKeys(fn ($r) => [(int) $r => $letra])->all();

        return $rastreio;
    }

    public static function guardarEtiqueta(MapaAplicacao $mapa, int $n, string $bytes, User $por): void
    {
        self::exigirQuemAplica($por);

        if ($n < 1 || $n > MapaAplicacao::MAX_ETIQUETAS) {
            throw new FichaInvalida('Escolha uma das etiquetas.');
        }

        $caminho = 'etiquetas/'.$mapa->conta_id.'/'.str()->random(40).'.jpg';
        $jpeg = EtiquetaImagem::preparar($bytes);
        $fotos = $mapa->fotos_etiquetas ?? [];
        $anterior = $fotos[$n] ?? null;
        $fotos[$n] = $caminho;

        Storage::disk('docs')->put($caminho, $jpeg);

        try {
            $mapa->update(['fotos_etiquetas' => $fotos]);
        } catch (FichaTravada $e) {
            Storage::disk('docs')->delete($caminho);

            throw $e;
        }

        if ($anterior) {
            Storage::disk('docs')->delete($anterior);
        }
    }

    /** O profissional assina a declaração: a ficha e a aplicação ficam fechadas. */
    public static function finalizar(Ficha $ficha, User $por, string $dataUrl, string $conselho, string $numero): Ficha
    {
        self::exigirQuemAplica($por);

        $conselho = self::texto($conselho, 40);
        $numero = self::texto($numero, 40);

        return DB::transaction(function () use ($ficha, $por, $dataUrl, $conselho, $numero) {
            $atual = Ficha::query()->lockForUpdate()->findOrFail($ficha->id);

            if ($atual->status !== StatusFicha::Assinada) {
                throw new FichaTravada('Só dá para finalizar uma ficha assinada pelo paciente.');
            }

            if ($conselho === null || $numero === null) {
                throw new FichaInvalida('Informe o conselho e o número de inscrição.');
            }

            if ($atual->tipoPlano() !== TipoPlano::Nenhum && ! $atual->mapas()->exists()) {
                throw new FichaInvalida('Registre a aplicação antes de finalizar.');
            }

            $atual->update([
                'status' => StatusFicha::Finalizada,
                'assinatura_profissional_path' => AssinaturaImagem::salvar($dataUrl, $atual->conta_id),
                'finalizada_em' => now(),
                'finalizada_por' => $por->id,
                'profissional_id' => $por->id,
                'profissional_nome' => $por->name,
                'conselho' => $conselho,
                'conselho_numero' => $numero,
                'profissional_cpf' => $por->cpf,
            ]);

            $por->forceFill(['conselho' => $conselho, 'conselho_numero' => $numero])->save();

            // Ficha aberta pelo agendamento: o atendimento passa a realizado.
            $atendimento = $atual->atendimento;

            if ($atendimento && in_array($atendimento->status, [StatusAtendimento::Agendado], true)) {
                $atendimento->update(['status' => StatusAtendimento::Realizado]);
            }

            self::registrar($atual, $por, 'finalizada');

            return $atual;
        });
    }

    private static function exigirQuemAplica(User $por): void
    {
        if (! PermissoesFicha::aplica($por)) {
            throw new FichaInvalida('Só o profissional ou o administrador registra a aplicação.');
        }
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
