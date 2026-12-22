<?php

namespace App\Domain\Estoque;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Estoque\Models\CompraItem;
use App\Domain\Estoque\Models\EstoqueLote;
use App\Domain\Estoque\Models\EstoqueMovimento;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\TipoItem;
use App\Domain\Produtos\Models\Produto;
use App\Models\User;
use App\Support\Dinheiro;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Única porta de gravação de lotes e movimentos. Quantidades em centésimos da unidade do produto (int).
 * A trava é sempre no produto, por id, e vem depois de qualquer outra (venda, atendimento, ficha, mapa).
 */
class EstoqueFluxo
{
    /** A clínica atual controla estoque (e o plano dela tem o financeiro)? */
    public static function ligado(): bool
    {
        $id = app(ContaAtual::class)->id();
        $conta = $id === null ? null : Conta::with('plano')->find($id);

        return $conta !== null && $conta->controla_estoque && ($conta->plano?->modulo_financeiro ?? true);
    }

    /** Liga ou desliga o controle e escolhe os produtos. Ao religar, tudo recomeça de agora: o que houve no intervalo não conta. */
    public static function configurar(bool $ligar, array $produtos): void
    {
        DB::transaction(function () use ($ligar, $produtos) {
            $conta = Conta::findOrFail(app(ContaAtual::class)->exigir());
            $religou = $ligar && ! $conta->controla_estoque;
            $conta->update(['controla_estoque' => $ligar]);

            if (! $ligar) {
                return;
            }

            Produto::whereIn('id', $produtos)->when(! $religou, fn ($query) => $query->whereNull('controla_estoque_desde'))->update(['controla_estoque_desde' => now()]);
            Produto::whereNotIn('id', $produtos)->whereNotNull('controla_estoque_desde')->update(['controla_estoque_desde' => null]);
        });
    }

    public static function saldo(Produto $produto): int
    {
        return Dinheiro::doBanco((string) EstoqueMovimento::ativos()->where('produto_id', $produto->id)->sum('quantidade'));
    }

    /** Este produto conta no estoque para algo que aconteceu neste dia? */
    public static function conta(Produto $produto, Carbon $dia): bool
    {
        return $produto->controla_estoque_desde !== null && $dia->toDateString() >= Fuso::local($produto->controla_estoque_desde)->toDateString();
    }

    public static function entrarCompra(CompraItem $item, User $autor): void
    {
        $dia = $item->compra->data;

        if (self::ligado() && self::conta($item->produto, $dia)) {
            self::entrar($item->produto, $item->quantidade * Dinheiro::doBanco($item->conteudo), $dia, TipoMovimento::Compra, $autor,
                $item->lote, $item->validade, Dinheiro::doBanco($item->total), $item);
        }
    }

    /** A compra foi cancelada: os lotes dela somem e o que já tinha saído passa para outro lote ou fica sem lote. */
    public static function retirarCompra(CompraItem $item, User $autor): void
    {
        DB::transaction(function () use ($item, $autor) {
            self::travar([$item->produto_id]);
            $lotes = EstoqueLote::where('compra_item_id', $item->id)->pluck('id');

            EstoqueMovimento::ativos()->whereIn('estoque_lote_id', $lotes)->where('quantidade', '>', 0)->update(self::estorno($autor, 'Compra cancelada'));
            EstoqueMovimento::ativos()->whereIn('estoque_lote_id', $lotes)->update(['estoque_lote_id' => null, 'custo' => null]);
            self::cobrirSemLote($item->produto);
        });
    }

    /** @return Collection<int, EstoqueMovimento> um movimento por lote usado; o que faltar fica sem lote */
    public static function sair(Produto $produto, int $quantidade, Carbon $dia, TipoMovimento $tipo, ?User $autor, array $origem = [], ?string $lote = null): Collection
    {
        return DB::transaction(function () use ($produto, $quantidade, $dia, $tipo, $autor, $origem, $lote) {
            self::travar([$produto->id]);
            $lote = self::limpo($lote);

            return collect(self::escolher($produto, $quantidade, $dia, $lote, $tipo === TipoMovimento::Contagem))
                ->map(fn (array $parte) => EstoqueMovimento::create($origem + self::campos($parte) + [
                    'produto_id' => $produto->id, 'tipo' => $tipo, 'dia' => $dia->toDateString(), 'lote_informado' => $lote, 'registrado_por' => $autor?->id,
                ]));
        });
    }

    /** Produtos vendidos nesta venda. Chamado uma vez, ao registrar. */
    public static function conferirVenda(Venda $venda, User $autor): void
    {
        $itens = $venda->itens()->where('tipo', TipoItem::Produto)->with('produto')->get();

        if ($itens->isEmpty() || ! self::ligado()) {
            return;
        }

        self::travar($itens->pluck('produto_id')->all());

        foreach ($itens as $item) {
            if ($item->produto && self::conta($item->produto, $venda->data)) {
                self::sair($item->produto, $item->quantidade * $item->produto->conteudoCentesimos(), $venda->data, TipoMovimento::Venda, $autor, ['venda_item_id' => $item->id]);
            }
        }
    }

    public static function devolverVenda(Venda $venda, User $autor): void
    {
        self::devolver(fn ($query) => $query->whereIn('venda_item_id', $venda->itens()->pluck('id')), $autor, 'Venda cancelada');
    }

    /** Põe as baixas de acordo com o que está no mapa. Pode ser chamado quantas vezes for. */
    public static function conferirMapa(MapaAplicacao $mapa): void
    {
        // Desligado, nada muda: nem baixa nova, nem devolução do que já saiu.
        if (! self::ligado()) {
            return;
        }

        DB::transaction(function () use ($mapa) {
            $dia = $mapa->aplicada_em;
            $consumo = ConsumoDoMapa::de($mapa);
            $doMapa = fn () => EstoqueMovimento::ativos()->where('mapa_aplicacao_id', $mapa->id)
                ->whereHas('produto', fn ($query) => $query->whereNotNull('controla_estoque_desde'));

            $jaSaiu = $doMapa()->pluck('produto_id')->unique();
            // Quem já saiu continua valendo. O que ainda não saiu só entra se o mapa é de depois do início do controle.
            $linhas = collect($consumo['linhas'])
                ->filter(fn (array $l) => $jaSaiu->contains($l['produto']->id) || (self::conta($l['produto'], $dia) && ($mapa->wasRecentlyCreated || $mapa->created_at >= $l['produto']->controla_estoque_desde)))
                ->keyBy(fn (array $l) => implode('|', [$l['produto']->id, mb_strtolower((string) $l['lote']), $l['quantidade'], $dia->toDateString()]));

            self::travar([...$linhas->pluck('produto.id')->all(), ...$doMapa()->pluck('produto_id')->all()]);
            $saidas = $doMapa()->get(['id', 'produto_id', 'pedido']);
            $atuais = $saidas->pluck('pedido')->unique();
            // O cadastro mudou de nome e o texto do mapa não: sem saber de quem é, o que saiu fica como está.
            $incerto = $consumo['semCadastro'] !== [] && ! $mapa->wasChanged(['produto', 'rastreio', 'deleted_at']);
            $sobram = $saidas->when($incerto, fn (Collection $c) => $c->whereIn('produto_id', $linhas->pluck('produto.id')))->pluck('pedido')->unique()->diff($linhas->keys());
            $sobram->isEmpty() || self::devolver(fn ($query) => $query->whereIn('id', $doMapa()->whereIn('pedido', $sobram)->pluck('id')), self::autor(), 'Mapa alterado');

            foreach ($linhas->except($atuais->all()) as $pedido => $l) {
                self::sair($l['produto'], $l['quantidade'], $dia, TipoMovimento::Aplicacao, self::autor(), ['mapa_aplicacao_id' => $mapa->id, 'pedido' => $pedido], $l['lote']);
            }
        });
    }

    public static function devolverMapa(MapaAplicacao $mapa): void
    {
        self::devolver(fn ($query) => $query->where('mapa_aplicacao_id', $mapa->id), self::autor(), 'Mapa excluído');
    }

    /** Acerta o saldo pelo que foi contado na prateleira. */
    public static function contar(Produto $produto, int $contado, User $autor, ?string $lote = null, ?Carbon $validade = null): void
    {
        if ($contado < 0) {
            throw new VendaInvalida('Informe a quantidade contada.');
        }

        DB::transaction(function () use ($produto, $contado, $autor, $lote, $validade) {
            self::travar([$produto->id]);
            self::cobrirSemLote($produto, comVencidos: true); // o que saiu sem lote veio de algum que está aqui
            $diferenca = $contado - self::saldo($produto);

            if ($diferenca > 0) {
                $atual = $produto->fresh();
                $custo = $atual->custo;
                $custo = $custo === null || $atual->faltaConteudo() ? null : self::proporcional($diferenca, Dinheiro::doBanco($custo), $atual->conteudoCentesimos());
                self::entrar($produto, $diferenca, Fuso::hoje(), TipoMovimento::Contagem, $autor, $lote, $validade, $custo);
            } elseif ($diferenca < 0) {
                self::sair($produto, -$diferenca, Fuso::hoje(), TipoMovimento::Contagem, $autor);
            }
        });
    }

    public static function descartar(EstoqueLote $lote, int $quantidade, User $autor, string $motivo): void
    {
        DB::transaction(function () use ($lote, $quantidade, $autor, $motivo) {
            self::travar([$lote->produto_id]);
            $atual = EstoqueLote::findOrFail($lote->id);

            if ($quantidade <= 0 || $quantidade > $atual->saldo()) {
                throw new VendaInvalida('Este lote não tem essa quantidade.');
            }

            EstoqueMovimento::create(self::campos([$atual, $quantidade]) + [
                'produto_id' => $atual->produto_id, 'tipo' => TipoMovimento::Descarte, 'lote_informado' => $atual->lote, 'dia' => Fuso::hoje()->toDateString(), 'motivo' => $motivo, 'registrado_por' => $autor->id,
            ]);
        });
    }

    /** O lote que sairia agora, para sugerir na tela. */
    public static function proximoLote(Produto $produto): ?EstoqueLote
    {
        return self::disponiveis($produto, Fuso::hoje())->first();
    }

    private static function entrar(Produto $produto, int $quantidade, Carbon $dia, TipoMovimento $tipo, User $autor, ?string $lote, ?Carbon $validade, ?int $custo, ?CompraItem $item = null): void
    {
        DB::transaction(function () use ($produto, $quantidade, $dia, $tipo, $autor, $lote, $validade, $custo, $item) {
            self::travar([$produto->id]);
            $custo = $custo === null ? null : Dinheiro::paraBanco($custo);
            $novo = EstoqueLote::create([
                'produto_id' => $produto->id, 'compra_item_id' => $item?->id, 'lote' => self::limpo($lote), 'validade' => $validade,
                'quantidade' => Dinheiro::paraBanco($quantidade), 'custo_total' => $custo,
            ]);
            EstoqueMovimento::create([
                'produto_id' => $produto->id, 'estoque_lote_id' => $novo->id, 'tipo' => $tipo, 'quantidade' => $novo->quantidade, 'custo' => $custo,
                'dia' => $dia->toDateString(), 'registrado_por' => $autor->id,
            ]);
            self::cobrirSemLote($produto);
        });
    }

    /** O que saiu sem ter de onde (compra lançada depois) passa a sair dos lotes que existem agora. */
    private static function cobrirSemLote(Produto $produto, bool $comVencidos = false): void
    {
        foreach (EstoqueMovimento::ativos()->where('produto_id', $produto->id)->whereNull('estoque_lote_id')->orderBy('id')->get() as $saida) {
            $partes = self::escolher($produto, -Dinheiro::doBanco($saida->quantidade), $saida->dia, $saida->lote_informado,
                $comVencidos || in_array($saida->tipo, [TipoMovimento::Contagem, TipoMovimento::Descarte], true));

            foreach ($partes as $i => $parte) {
                ($i === 0 ? $saida : $saida->replicate())->fill(self::campos($parte))->save();
            }
        }
    }

    /**
     * Reparte a quantidade: o lote informado, depois o que vence antes. Lote vencido na data só sai se foi informado ou na contagem.
     *
     * @return list<array{?EstoqueLote, int}>
     */
    private static function escolher(Produto $produto, int $quantidade, Carbon $dia, ?string $informado, bool $comVencidos): array
    {
        $partes = [];

        foreach (self::disponiveis($produto, $dia, $informado, $comVencidos) as $lote) {
            if ($quantidade === 0) {
                break;
            }

            $usa = min($quantidade, $lote->saldo());
            $partes[] = [$lote, $usa];
            $quantidade -= $usa;
        }

        return $quantidade > 0 ? [...$partes, [null, $quantidade]] : $partes;
    }

    /** @return Collection<int, EstoqueLote> na ordem em que saem */
    private static function disponiveis(Produto $produto, Carbon $dia, ?string $informado = null, bool $comVencidos = false): Collection
    {
        $eh = fn (EstoqueLote $l) => $informado !== null && mb_strtolower((string) $l->lote) === mb_strtolower($informado);

        return EstoqueLote::comSaldo()->where('produto_id', $produto->id)->get()
            ->filter(fn (EstoqueLote $l) => $comVencidos || $eh($l) || ! $l->vencidoEm($dia))
            ->sortBy(fn (EstoqueLote $l) => [$eh($l) ? 0 : 1, $l->validade?->toDateString() ?? '9999-12-31', $l->id])->values();
    }

    /** @param array{?EstoqueLote, int} $parte */
    private static function campos(array $parte): array
    {
        [$lote, $quantidade] = $parte;
        $custo = $lote?->custo_total === null ? null : self::proporcional($quantidade, Dinheiro::doBanco($lote->custo_total), Dinheiro::doBanco($lote->quantidade));

        return ['estoque_lote_id' => $lote?->id, 'quantidade' => Dinheiro::paraBanco(-$quantidade), 'custo' => $custo === null ? null : Dinheiro::paraBanco($custo)];
    }

    private static function devolver(callable $filtro, ?User $autor, string $motivo): void
    {
        DB::transaction(function () use ($filtro, $autor, $motivo) {
            self::travar(EstoqueMovimento::ativos()->tap($filtro)->pluck('produto_id')->all());
            $produtos = EstoqueMovimento::ativos()->tap($filtro)->pluck('produto_id')->unique();
            EstoqueMovimento::ativos()->tap($filtro)->update(self::estorno($autor, $motivo));
            // O que voltou para o lote pode cobrir outra saída que estava sem lote.
            Produto::whereIn('id', $produtos)->orderBy('id')->get()->each(fn (Produto $p) => self::cobrirSemLote($p));
        });
    }

    private static function estorno(?User $autor, string $motivo): array
    {
        return ['estornado_em' => now(), 'estornado_por' => $autor?->id, 'motivo_estorno' => $motivo];
    }

    /** Uma pessoa por vez em cada produto, sem impedir quem só grava uma linha que aponta para ele. */
    public static function travar(array $produtoIds): void
    {
        Produto::query()->whereIn('id', array_unique($produtoIds))->orderBy('id')->lock('for no key update')->pluck('id');
    }

    /** parte/todo do valor, com meio centavo para cima */
    private static function proporcional(int $parte, int $valor, int $todo): int
    {
        return intdiv(2 * $parte * $valor + $todo, 2 * $todo);
    }

    private static function limpo(?string $lote): ?string
    {
        return trim((string) $lote) === '' ? null : mb_substr(trim((string) $lote), 0, 60);
    }

    private static function autor(): ?User
    {
        $u = auth()->user();

        return $u instanceof User ? $u : null;
    }
}
