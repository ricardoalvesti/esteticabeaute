<?php

namespace App\Domain\Fiscal;

use App\Domain\Financeiro\Models\Venda;
use App\Domain\Fiscal\Canais\Canais;
use App\Domain\Fiscal\Jobs\CancelarNota;
use App\Domain\Fiscal\Jobs\EmitirNota;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Domain\Fiscal\Models\NotaEvento;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Models\User;
use App\Support\Dinheiro;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Única porta de gravação das notas. Toda mudança trava primeiro a venda e depois a nota,
 * e a conversa com o emissor acontece sempre pela fila, fora de transação.
 */
class NotaFluxo
{
    /** Emite a nota de um grupo de itens. Dois toques não criam duas, e item já coberto não entra de novo. */
    public static function emitir(Venda $venda, TipoNota $tipo, string $descricao, User $autor, ?string $grupo = null): NotaFiscal
    {
        return self::semDadosNoErro(fn () => DB::transaction(function () use ($venda, $tipo, $descricao, $autor, $grupo) {
            $venda = self::travarVenda($venda->id);
            $config = ConfiguracaoFiscal::atual();
            $grupos = MontaNota::grupos($venda, $tipo, $config);

            if ($grupo === null) {
                throw_if(count($grupos) > 1, new NotaInvalida('Esta venda pede mais de uma nota de serviço. Emita pela venda.'));
                $grupo = (string) array_key_first($grupos);
            }

            $doGrupo = collect($grupos)->first(fn (array $ids, int|string $g) => (string) $g === $grupo || in_array((int) $grupo, $ids, true)) ?? [];
            $livres = array_values(array_diff($doGrupo, MontaNota::cobertos($venda, $tipo)));
            $vivas = NotaFiscal::query()->where('venda_id', $venda->id)->where('tipo', $tipo)->where('situacao', '!=', SituacaoNota::Cancelada)->orderBy('id')->get();

            if ($livres === [] && ($nota = $vivas->first(fn (NotaFiscal $n) => $n->situacao !== SituacaoNota::Rejeitada))) {
                return $nota;
            }

            // '' já tomado por uma nota viva (troca de canal): usa o menor item livre.
            if ($livres !== [] && ($grupo !== '' || $vivas->contains(fn (NotaFiscal $n) => $n->grupo === '' && $n->situacao !== SituacaoNota::Rejeitada))) {
                $grupo = (string) min($livres);
            }

            // Rejeitada do mesmo grupo volta com o mesmo número; as outras que disputam os itens saem.
            $rejeitadas = $vivas->filter(fn (NotaFiscal $n) => $n->situacao === SituacaoNota::Rejeitada);

            if ($mesma = $rejeitadas->firstWhere('grupo', $grupo)) {
                return self::reenviar($mesma, $autor, $descricao ?: null);
            }

            foreach ($rejeitadas as $antiga) {
                $dela = array_filter(array_column($antiga->itens, 'item_id'));

                if ($grupo === '' || $dela === [] || array_intersect($dela, $livres)) {
                    self::cancelarAqui($antiga, $autor, 'Substituída por outra nota da mesma venda');
                }
            }

            $dados = self::fotografar($venda, $tipo, $descricao, $config, $livres);

            // A linha da série travada entrega um número de cada vez. Testes e produção contam separados.
            $onde = ['conta_id' => $venda->conta_id, 'tipo' => $tipo->value, 'ambiente' => $dados['ambiente']];
            DB::table('series_fiscais')->insertOrIgnore($onde + ['created_at' => now(), 'updated_at' => now()]);
            $serie = DB::table('series_fiscais')->where($onde)->lockForUpdate()->first();
            $numeroDaSerie = $tipo === TipoNota::Nfse ? (int) ($config->serie_nfse ?: 1) : (int) $serie->serie;

            // Nunca volta atrás: vale o maior entre o contador e o último número já usado nesta série.
            $usado = (int) NotaFiscal::query()->where('tipo', $tipo)->where('ambiente', $dados['ambiente'])->where('serie', $numeroDaSerie)->max('numero');
            $proximo = max($usado + 1, $numeroDaSerie === (int) $serie->serie ? (int) $serie->proximo_numero : 1);
            DB::table('series_fiscais')->where('id', $serie->id)->update(['serie' => $numeroDaSerie, 'proximo_numero' => $proximo + 1, 'updated_at' => now()]);

            $nota = NotaFiscal::create($dados + [
                'venda_id' => $venda->id, 'tipo' => $tipo, 'grupo' => $grupo, 'serie' => $numeroDaSerie, 'numero' => $proximo,
                'chave' => (string) Str::uuid(), 'situacao' => SituacaoNota::Pendente, 'criada_por' => $autor->id,
            ]);

            self::evento($nota, 'criada', null, $autor);
            EmitirNota::dispatch($nota->conta_id, $nota->id)->afterCommit();

            return $nota;
        }));
    }

    /** Rejeitada volta para a fila com os dados de agora e o mesmo número. */
    public static function reenviar(NotaFiscal $nota, User $autor, ?string $descricao = null): NotaFiscal
    {
        return self::semDadosNoErro(fn () => DB::transaction(function () use ($nota, $autor, $descricao) {
            $venda = self::travarVenda($nota->venda_id);
            $atual = self::travarNota($nota->id);

            if ($atual->situacao !== SituacaoNota::Rejeitada) {
                return $atual;
            }

            $config = ConfiguracaoFiscal::atual();
            $grupos = MontaNota::grupos($venda, $atual->tipo, $config);
            $doGrupo = $atual->grupo === ''
                ? array_merge(...array_values($grupos ?: [[]]))
                : collect($grupos)->first(fn (array $ids) => in_array((int) $atual->grupo, $ids, true)) ?? [];
            $livres = array_values(array_diff($doGrupo, MontaNota::cobertos($venda, $atual->tipo, $atual->id)));

            $dados = self::fotografar($venda, $atual->tipo, $descricao ?? (string) $atual->descricao, $config, $livres);

            // O ambiente faz parte do número: trocar de ambiente pede uma nota nova.
            if ($dados['ambiente'] !== $atual->ambiente) {
                throw new NotaInvalida('O ambiente mudou desde esta nota. Cancele esta e emita uma nova pela venda.');
            }

            $grupoNovo = $atual->grupo === '' || in_array((int) $atual->grupo, $livres, true) ? $atual->grupo : (string) min($livres);

            $atual->update($dados + ['situacao' => SituacaoNota::Pendente, 'motivo' => null, 'grupo' => $grupoNovo]);

            self::evento($atual, 'reenviada', null, $autor);
            EmitirNota::dispatch($atual->conta_id, $atual->id)->afterCommit();

            return $atual;
        }));
    }

    public static function cancelar(NotaFiscal $nota, User $autor, string $motivo, string $codigo = '9'): void
    {
        $motivo = trim($motivo);

        if (mb_strlen($motivo) < 15) {
            throw new NotaInvalida('Explique o motivo com pelo menos 15 letras.');
        }

        DB::transaction(function () use ($nota, $autor, $motivo, $codigo) {
            self::travarVenda($nota->venda_id);
            $atual = self::travarNota($nota->id);

            match ($atual->situacao) {
                SituacaoNota::Cancelada => throw new NotaInvalida('Esta nota já foi cancelada.'),
                SituacaoNota::Enviando => throw new NotaInvalida('Aguarde a resposta do emissor antes de cancelar.'),
                SituacaoNota::Autorizada => self::pedirCancelamento($atual, $autor, $motivo, $codigo),
                SituacaoNota::Pendente => $atual->envio_incerto
                    ? throw new NotaInvalida('Aguarde a resposta do emissor antes de cancelar.')
                    : self::cancelarAqui($atual, $autor, $motivo),
                default => self::cancelarAqui($atual, $autor, $motivo), // nunca foi autorizada
            };
        });
    }

    /** Chamado com a venda já travada, antes de cancelá-la. */
    public static function aoCancelarVenda(Venda $venda, User $autor): void
    {
        $vivas = NotaFiscal::query()->where('venda_id', $venda->id)->where('situacao', '!=', SituacaoNota::Cancelada)->lockForUpdate()->get();

        if ($vivas->contains(fn (NotaFiscal $n) => $n->envio_incerto || in_array($n->situacao, [SituacaoNota::Autorizada, SituacaoNota::Enviando], true))) {
            throw new NotaInvalida('Cancele a nota fiscal antes de cancelar a venda.');
        }

        $vivas->each(fn (NotaFiscal $n) => self::cancelarAqui($n, $autor, 'Venda cancelada'));
    }

    /** Envia uma nota da fila. Repetir o trabalho não envia de novo: só sai quem está Pendente. */
    public static function processar(int $notaId): void
    {
        $nota = DB::transaction(function () use ($notaId) {
            $nota = NotaFiscal::findOrFail($notaId);
            $venda = self::travarVenda($nota->venda_id, permitirCancelada: true);
            $atual = self::travarNota($notaId);

            if ($atual->situacao !== SituacaoNota::Pendente || $venda->cancelada_em) {
                return null;
            }

            $atual->update(['situacao' => SituacaoNota::Enviando, 'enviada_em' => now()]);

            return $atual;
        });

        if ($nota) {
            self::conversar($nota, fn (EmissorFiscal $e) => $e->emitir($nota));
        }
    }

    /** Nota sem resposta: pergunta antes de pensar em reenviar. */
    public static function conferir(int $notaId): void
    {
        $nota = NotaFiscal::findOrFail($notaId);

        if ($nota->situacao === SituacaoNota::Enviando) {
            self::conversar($nota, fn (EmissorFiscal $e) => $e->consultar($nota));
        }
    }

    public static function processarCancelamento(int $notaId): void
    {
        $nota = NotaFiscal::findOrFail($notaId);

        if ($nota->situacao !== SituacaoNota::Autorizada || ! $nota->cancelamento_pedido_em) {
            return;
        }

        try {
            $resposta = Canais::emissor($nota->canal)->cancelar($nota);
        } catch (Throwable $e) {
            self::semResposta($nota, $e);

            return;
        }

        DB::transaction(function () use ($nota, $resposta) {
            self::travarVenda($nota->venda_id, permitirCancelada: true);
            $atual = self::travarNota($nota->id);

            if ($atual->situacao !== SituacaoNota::Autorizada) {
                return;
            }

            if ($resposta->situacao === SituacaoNota::Cancelada) {
                $atual->update(['situacao' => SituacaoNota::Cancelada, 'cancelada_em' => now()]);
                self::evento($atual, 'cancelada');
            } else {
                $atual->update(['cancelamento_pedido_em' => null, 'motivo' => Str::limit((string) $resposta->motivo, 490)]);
                self::evento($atual, 'recusada', 'Cancelamento recusado');
            }
        });
    }

    private static function conversar(NotaFiscal $nota, Closure $pergunta): void
    {
        try {
            $resposta = $pergunta(Canais::emissor($nota->canal));
        } catch (Throwable $e) {
            self::semResposta($nota, $e); // fica "enviando"; a conferência resolve

            return;
        }

        DB::transaction(function () use ($nota, $resposta) {
            self::travarVenda($nota->venda_id, permitirCancelada: true);
            $atual = self::travarNota($nota->id);

            // Resposta sobre um envio que já não é o atual (houve reenvio no meio) não vale.
            if ($atual->situacao !== SituacaoNota::Enviando || ! $atual->enviada_em?->equalTo($nota->enviada_em)) {
                return;
            }

            if ($resposta->situacao === SituacaoNota::Autorizada) {
                $caminho = null;

                if ($resposta->xml !== null) {
                    $caminho = "notas/{$atual->conta_id}/{$atual->chave}.xml";
                    // O disco não lança sozinho: sem o arquivo, a nota segue "enviando" e é consultada de novo.
                    throw_unless(Storage::disk('docs')->put($caminho, $resposta->xml), new RuntimeException('Não foi possível gravar o XML da nota.'));
                }

                $atual->update([
                    'situacao' => SituacaoNota::Autorizada, 'chave_acesso' => $resposta->chaveAcesso, 'protocolo' => $resposta->protocolo,
                    'xml_path' => $caminho, 'emitida_em' => now(), 'motivo' => null, 'envio_incerto' => false,
                ]);
                self::evento($atual, 'autorizada');
            } elseif ($resposta->situacao === SituacaoNota::Rejeitada) {
                $atual->update(['situacao' => SituacaoNota::Rejeitada, 'motivo' => Str::limit((string) $resposta->motivo, 490), 'envio_incerto' => false]);
                self::evento($atual, 'rejeitada', $atual->motivo);
            } elseif ($resposta->situacao === SituacaoNota::Pendente) {
                // Não achou agora: pode reenviar, mas sem dar a nota como não emitida.
                $atual->update(['situacao' => SituacaoNota::Pendente, 'envio_incerto' => true]);
                EmitirNota::dispatch($atual->conta_id, $atual->id)->afterCommit();
            }
        });
    }

    private static function semResposta(NotaFiscal $nota, Throwable $e): void
    {
        // Só o tipo do erro: a mensagem pode trazer dados do tomador.
        Log::warning('Nota fiscal sem resposta do emissor.', ['nota' => $nota->id, 'erro' => $e::class]);
        NotaFiscal::query()->whereKey($nota->id)->where('situacao', SituacaoNota::Enviando)->update(['envio_incerto' => true]);
        // Um registro por falha seguida, não um a cada conferência.
        if (NotaEvento::query()->where('nota_id', $nota->id)->latest('id')->value('tipo') !== 'sem_resposta') {
            self::evento($nota, 'sem_resposta');
        }
    }

    private static function fotografar(Venda $venda, TipoNota $tipo, string $descricao, ConfiguracaoFiscal $config, array $ids): array
    {
        if ($faltas = PendenciasFiscais::da($venda, $tipo, $ids)) {
            throw new NotaInvalida($faltas[0]['texto']);
        }

        $itens = MontaNota::itens($venda, $tipo, $config, $ids);

        if ($itens === []) {
            throw new NotaInvalida('Esta venda não tem valor para esta nota.');
        }

        return [
            'canal' => $tipo === TipoNota::Nfse ? $config->canal_nfse : $config->canal_nfce,
            'ambiente' => $config->ambiente,
            'valor' => Dinheiro::paraBanco(array_sum(array_column($itens, 'total'))),
            'emitente' => MontaNota::emitente($config),
            'tomador' => MontaNota::tomador($venda),
            'itens' => $itens,
            'descricao' => $tipo === TipoNota::Nfse ? Str::limit(trim($descricao) ?: $config->descricao_servico, 197) : null,
        ];
    }

    /** O erro do banco leva os valores gravados (nome, CPF) na mensagem: não pode chegar ao log assim. */
    private static function semDadosNoErro(Closure $fazer): mixed
    {
        try {
            return $fazer();
        } catch (QueryException $e) {
            throw new RuntimeException('Não foi possível gravar a nota (erro '.$e->getCode().' do banco).');
        }
    }

    private static function pedirCancelamento(NotaFiscal $nota, User $autor, string $motivo, string $codigo): void
    {
        $nota->update(['cancelamento_pedido_em' => now(), 'motivo_cancelamento' => $motivo, 'codigo_cancelamento' => $codigo, 'cancelada_por' => $autor->id, 'motivo' => null]);
        self::evento($nota, 'cancelamento', $motivo, $autor);
        CancelarNota::dispatch($nota->conta_id, $nota->id)->afterCommit();
    }

    private static function cancelarAqui(NotaFiscal $nota, User $autor, string $motivo): void
    {
        $nota->update(['situacao' => SituacaoNota::Cancelada, 'cancelada_em' => now(), 'cancelada_por' => $autor->id, 'motivo_cancelamento' => $motivo]);
        self::evento($nota, 'cancelada', $motivo, $autor);
    }

    private static function travarVenda(int $id, bool $permitirCancelada = false): Venda
    {
        $venda = Venda::query()->lockForUpdate()->findOrFail($id);

        if ($venda->cancelada_em && ! $permitirCancelada) {
            throw new NotaInvalida('Esta venda foi cancelada.');
        }

        return $venda->load(['itens', 'paciente']);
    }

    private static function travarNota(int $id): NotaFiscal
    {
        return NotaFiscal::query()->lockForUpdate()->findOrFail($id);
    }

    private static function evento(NotaFiscal $nota, string $tipo, ?string $mensagem = null, ?User $autor = null): void
    {
        $nota->eventos()->create(['tipo' => $tipo, 'mensagem' => $mensagem, 'criado_por' => $autor?->id]);
    }
}
