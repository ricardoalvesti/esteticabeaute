<?php

namespace App\Domain\Estoque;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Estoque\Models\Compra;
use App\Domain\Estoque\Models\CompraItem;
use App\Domain\Estoque\Models\Fornecedor;
use App\Domain\Financeiro\CategoriasPadrao;
use App\Domain\Financeiro\DespesaFluxo;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\CategoriaDespesa;
use App\Domain\Financeiro\Parcelamento;
use App\Domain\Produtos\Models\Produto;
use App\Models\User;
use App\Support\Dinheiro;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Única porta de gravação das compras. Atualiza o custo do produto e, se a clínica controla, o estoque. */
class CompraFluxo
{
    private const MAX_TOTAL = 9_999_999_999;

    /**
     * @param  array{chave: string, fornecedor_id: int, data: Carbon, nota_numero?: ?string, observacoes?: ?string,
     *     pagamento?: array{pago: bool, vezes: int, primeiro_vencimento: ?Carbon, forma_id: ?int},
     *     itens: list<array{produto_id: int, quantidade: int, custo: int, conteudo?: ?int, lote?: ?string, validade?: ?Carbon}>}  $dados
     */
    public static function registrar(array $dados, User $autor): Compra
    {
        return DB::transaction(function () use ($dados, $autor) {
            if ($dados['itens'] === []) {
                throw new VendaInvalida('Adicione pelo menos um produto.');
            }

            // Clínica antes dos produtos, na mesma ordem da venda: senão as duas se travam uma à outra.
            Conta::query()->whereKey(app(ContaAtual::class)->exigir())->lock('for no key update')->first();
            // A trava nos produtos também faz o segundo toque em Salvar esperar o primeiro.
            EstoqueFluxo::travar(array_column($dados['itens'], 'produto_id'));

            if ($existente = Compra::where('chave', $dados['chave'])->first()) {
                return $existente;
            }

            if ($dados['data']->copy()->startOfDay()->gt(Fuso::hoje())) {
                throw new VendaInvalida('A data da compra não pode ser no futuro.');
            }

            $total = 0;

            foreach ($dados['itens'] as $i) {
                if ($i['quantidade'] < 1 || $i['custo'] < 0) {
                    throw new VendaInvalida('Confira a quantidade e o custo dos produtos.');
                }

                $total += $i['quantidade'] * $i['custo'];
            }

            if ($total > self::MAX_TOTAL) {
                throw new VendaInvalida('O total está alto demais. Confira a quantidade e o custo.');
            }

            $compra = Compra::create([
                'chave' => $dados['chave'],
                'fornecedor_id' => Fornecedor::findOrFail($dados['fornecedor_id'])->id,
                'data' => $dados['data'],
                'nota_numero' => $dados['nota_numero'] ?? null,
                'total' => Dinheiro::paraBanco($total),
                'observacoes' => $dados['observacoes'] ?? null,
                'criada_por' => $autor->id,
            ]);

            foreach ($dados['itens'] as $i) {
                $produto = Produto::with('marca')->findOrFail($i['produto_id']);
                $lote = trim((string) ($i['lote'] ?? ''));

                if ($produto->faltaConteudo() && ($i['conteudo'] ?? 0) > 0) {
                    $produto->update(['conteudo' => Dinheiro::paraBanco($i['conteudo'])]);
                }

                $item = $compra->itens()->create([
                    'produto_id' => $produto->id,
                    'descricao' => $produto->rotulo(),
                    'quantidade' => $i['quantidade'],
                    'custo_unitario' => Dinheiro::paraBanco($i['custo']),
                    'total' => Dinheiro::paraBanco($i['quantidade'] * $i['custo']),
                    'conteudo' => Dinheiro::paraBanco($produto->conteudoCentesimos()),
                    'lote' => $lote === '' ? null : $lote,
                    'validade' => $i['validade'] ?? null,
                    'custo_anterior' => $produto->custo,
                ]);

                if (CompraItem::ultimoDe($produto->id)?->is($item)) {
                    $produto->update(['custo' => $item->custo_unitario]);
                }

                EstoqueFluxo::entrarCompra($item->setRelation('compra', $compra)->setRelation('produto', $produto), $autor);
            }

            self::lancarConta($compra, $total, $dados['pagamento'] ?? null, $autor);

            return $compra->load('itens');
        });
    }

    /** Toda compra com valor vira conta a pagar. Sem dizer nada, já foi paga na data dela. */
    private static function lancarConta(Compra $compra, int $total, ?array $pagamento, User $autor): void
    {
        if ($total === 0) {
            return;
        }

        $pago = $pagamento['pago'] ?? true;
        $vezes = $pago ? 1 : max(1, (int) $pagamento['vezes']);

        if ($vezes > DespesaFluxo::MAX_VEZES) {
            throw new VendaInvalida('Divida em no máximo '.DespesaFluxo::MAX_VEZES.' vezes.');
        }

        if (! $pago && ($pagamento['primeiro_vencimento'] ?? null) === null) {
            throw new VendaInvalida('Informe o primeiro vencimento.');
        }

        if ($total < $vezes) {
            throw new VendaInvalida('O total é baixo demais para tantas vezes.');
        }

        DespesaFluxo::lancar([
            'chave' => $compra->chave,
            'categoria_id' => CategoriaDespesa::where('sistema', CategoriasPadrao::COMPRAS)->firstOrFail()->id,
            'descricao' => 'Compra · '.$compra->fornecedor->nome.($compra->nota_numero ? ' · nota '.$compra->nota_numero : ''),
            'valores' => Parcelamento::dividir($total, $vezes),
            'vencimento' => $pago ? $compra->data : $pagamento['primeiro_vencimento'],
            'pago' => $pago ? ['em' => $compra->data, 'forma_id' => $pagamento['forma_id'] ?? null] : null,
            'fornecedor_id' => $compra->fornecedor_id,
            'compra_id' => $compra->id,
        ], $autor);
    }

    public static function cancelar(Compra $compra, User $autor, string $motivo): void
    {
        DB::transaction(function () use ($compra, $autor, $motivo) {
            $atual = Compra::query()->lockForUpdate()->findOrFail($compra->id);

            if ($atual->cancelada_em) {
                throw new VendaInvalida('Esta compra já foi cancelada.');
            }

            $itens = $atual->itens()->with('produto')->get();
            EstoqueFluxo::travar($itens->pluck('produto_id')->all());
            // Só volta o custo de quem ainda está com o desta compra.
            $eraOUltimo = $itens->filter(fn (CompraItem $i) => CompraItem::ultimoDe($i->produto_id)?->is($i) && $i->produto->custo === $i->custo_unitario);

            $atual->update(['cancelada_em' => now(), 'cancelada_por' => $autor->id, 'motivo_cancelamento' => $motivo]);

            // A compra seguinte guardou como "custo anterior" o desta: passa a guardar o de antes dela.
            foreach ($itens->groupBy('produto_id') as $doProduto) {
                CompraItem::where('produto_id', $doProduto->first()->produto_id)->where('id', '>', $doProduto->last()->id)
                    ->whereHas('compra', fn ($query) => $query->ativas())->orderBy('id')->limit(1)->get()
                    ->filter(fn (CompraItem $i) => $i->custo_anterior === $doProduto->last()->custo_unitario)
                    ->each(fn (CompraItem $i) => $i->update(['custo_anterior' => $doProduto->first()->custo_anterior]));
            }

            foreach ($eraOUltimo as $item) {
                $primeiro = $itens->firstWhere('produto_id', $item->produto_id); // o produto pode aparecer em dois lotes
                $item->produto->update(['custo' => CompraItem::ultimoDe($item->produto_id)?->custo_unitario ?? $primeiro->custo_anterior]);
            }

            DespesaFluxo::cancelarDaCompra($atual, $autor);
            $itens->each(fn (CompraItem $item) => EstoqueFluxo::retirarCompra($item, $autor));
        });
    }
}
