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
    /** Devolve a nota viva da venda; dois toques não criam duas. */
    public static function emitir(Venda $venda, TipoNota $tipo, string $descricao, User $autor): NotaFiscal
    {
        return self::semDadosNoErro(fn () => DB::transaction(function () use ($venda, $tipo, $descricao, $autor) {
            $venda = self::travarVenda($venda->id);

            if ($nota = self::viva($venda, $tipo)) {
                return $nota->situacao === SituacaoNota::Rejeitada ? self::reenviar($nota, $autor, $descricao) : $nota;
            }

            $config = ConfiguracaoFiscal::atual();
            $dados = self::fotografar($venda, $tipo, $descricao, $config);

            // A linha da série travada entrega um número de cada vez.
            DB::table('series_fiscais')->insertOrIgnore([
                'conta_id' => $venda->conta_id, 'tipo' => $tipo->value, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $serie = DB::table('series_fiscais')->where('conta_id', $venda->conta_id)->where('tipo', $tipo->value)->lockForUpdate()->first();
            DB::table('series_fiscais')->where('id', $serie->id)->update(['proximo_numero' => $serie->proximo_numero + 1, 'updated_at' => now()]);

            $nota = NotaFiscal::create($dados + [
                'venda_id' => $venda->id, 'tipo' => $tipo, 'serie' => $serie->serie, 'numero' => $serie->proximo_numero,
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

            $atual->update(self::fotografar($venda, $atual->tipo, $descricao ?? (string) $atual->descricao, ConfiguracaoFiscal::atual()) + [
                'situacao' => SituacaoNota::Pendente, 'motivo' => null,
            ]);

            self::evento($atual, 'reenviada', null, $autor);
            EmitirNota::dispatch($atual->conta_id, $atual->id)->afterCommit();

            return $atual;
        }));
    }

    public static function cancelar(NotaFiscal $nota, User $autor, string $motivo): void
    {
        $motivo = trim($motivo);

        if (mb_strlen($motivo) < 15) {
            throw new NotaInvalida('Explique o motivo com pelo menos 15 letras.');
        }

        DB::transaction(function () use ($nota, $autor, $motivo) {
            self::travarVenda($nota->venda_id);
            $atual = self::travarNota($nota->id);

            match ($atual->situacao) {
                SituacaoNota::Cancelada => throw new NotaInvalida('Esta nota já foi cancelada.'),
                SituacaoNota::Enviando => throw new NotaInvalida('Aguarde a resposta do emissor antes de cancelar.'),
                SituacaoNota::Autorizada => self::pedirCancelamento($atual, $autor, $motivo),
                default => self::cancelarAqui($atual, $autor, $motivo), // nunca foi autorizada
            };
        });
    }

    /** Chamado com a venda já travada, antes de cancelá-la. */
    public static function aoCancelarVenda(Venda $venda, User $autor): void
    {
        $vivas = NotaFiscal::query()->where('venda_id', $venda->id)->where('situacao', '!=', SituacaoNota::Cancelada)->lockForUpdate()->get();

        if ($vivas->contains(fn (NotaFiscal $n) => in_array($n->situacao, [SituacaoNota::Autorizada, SituacaoNota::Enviando], true))) {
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
                    'xml_path' => $caminho, 'emitida_em' => now(), 'motivo' => null,
                ]);
                self::evento($atual, 'autorizada');
            } elseif ($resposta->situacao === SituacaoNota::Rejeitada) {
                $atual->update(['situacao' => SituacaoNota::Rejeitada, 'motivo' => Str::limit((string) $resposta->motivo, 490)]);
                self::evento($atual, 'rejeitada', $atual->motivo);
            } elseif ($resposta->situacao === SituacaoNota::Pendente) {
                $atual->update(['situacao' => SituacaoNota::Pendente]); // nunca chegou: pode reenviar
                EmitirNota::dispatch($atual->conta_id, $atual->id)->afterCommit();
            }
        });
    }

    private static function semResposta(NotaFiscal $nota, Throwable $e): void
    {
        // Só o tipo do erro: a mensagem pode trazer dados do tomador.
        Log::warning('Nota fiscal sem resposta do emissor.', ['nota' => $nota->id, 'erro' => $e::class]);
        // Um registro por falha seguida, não um a cada conferência.
        if (NotaEvento::query()->where('nota_id', $nota->id)->latest('id')->value('tipo') !== 'sem_resposta') {
            self::evento($nota, 'sem_resposta');
        }
    }

    private static function fotografar(Venda $venda, TipoNota $tipo, string $descricao, ConfiguracaoFiscal $config): array
    {
        if ($faltas = PendenciasFiscais::da($venda, $tipo)) {
            throw new NotaInvalida($faltas[0]['texto']);
        }

        $itens = MontaNota::itens($venda, $tipo, $config);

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

    private static function pedirCancelamento(NotaFiscal $nota, User $autor, string $motivo): void
    {
        $nota->update(['cancelamento_pedido_em' => now(), 'motivo_cancelamento' => $motivo, 'cancelada_por' => $autor->id, 'motivo' => null]);
        self::evento($nota, 'cancelamento', $motivo, $autor);
        CancelarNota::dispatch($nota->conta_id, $nota->id)->afterCommit();
    }

    private static function cancelarAqui(NotaFiscal $nota, User $autor, string $motivo): void
    {
        $nota->update(['situacao' => SituacaoNota::Cancelada, 'cancelada_em' => now(), 'cancelada_por' => $autor->id, 'motivo_cancelamento' => $motivo]);
        self::evento($nota, 'cancelada', $motivo, $autor);
    }

    private static function viva(Venda $venda, TipoNota $tipo): ?NotaFiscal
    {
        return NotaFiscal::query()->where('venda_id', $venda->id)->where('tipo', $tipo)->where('situacao', '!=', SituacaoNota::Cancelada)->first();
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
