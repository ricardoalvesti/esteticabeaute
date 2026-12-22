<?php

namespace App\Filament\Clinica\Resources\Estoque\Acoes;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Estoque\ConsumoDoMapa;
use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Estoque\Models\EstoqueMovimento;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Produtos\Models\Produto;
use App\Support\Dinheiro;
use Closure;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;

/** O que a gravação fez no estoque, dito no aviso de "salvo". Avisa, nunca bloqueia. */
class EstoqueAviso
{
    public static function doMapa(Notification $notificacao, MapaAplicacao $mapa): Notification
    {
        if (! EstoqueFluxo::ligado()) {
            return $notificacao;
        }

        $sem = array_map(fn (string $nome) => $nome === ConsumoDoMapa::REGIAO_SEM_PRODUTO
            ? 'Há região sem produto: ela não saiu do estoque.'
            : "\"{$nome}\" não está no cadastro de produtos e não saiu do estoque.", ConsumoDoMapa::de($mapa)['semCadastro']);

        return self::dizer($notificacao, EstoqueMovimento::ativos()->where('mapa_aplicacao_id', $mapa->id)->with(['produto', 'lote'])->orderBy('id')->get(), $sem);
    }

    public static function daVenda(Notification $notificacao, Venda $venda): Notification
    {
        return self::dizer($notificacao, EstoqueMovimento::ativos()->whereIn('venda_item_id', $venda->itens->pluck('id'))->with(['produto', 'lote'])->orderBy('id')->get());
    }

    /** Ao escolher o produto, sugere o lote que sai primeiro. Não mexe no que a pessoa digitou. */
    public static function sugerirLote(Closure|string $unidade): Closure
    {
        return function (?string $state, ?string $old, Get $get, Set $set) use ($unidade): void {
            if (! EstoqueFluxo::ligado()) {
                return;
            }

            $u = $unidade instanceof Closure ? $unidade($get) : $unidade;
            $produtos = Produto::with('marca')->get();
            $lote = function (?string $nome) use ($produtos, $u) {
                $produto = filled($nome) ? ConsumoDoMapa::achar($produtos, $nome, $u) : null;

                return $produto?->controla_estoque_desde ? EstoqueFluxo::proximoLote($produto) : null;
            };

            $anterior = $lote($old);

            if ((filled($get('lote')) || filled($get('validade'))) && ($anterior === null || $get('lote') !== $anterior->lote)) {
                return;
            }

            $novo = $lote($state);
            $set('lote', $novo?->lote);
            $set('validade', $novo?->validade?->toDateString());
        };
    }

    /** @param list<string> $outras */
    private static function dizer(Notification $notificacao, Collection $saidas, array $outras = []): Notification
    {
        $frases = $saidas->groupBy('produto_id')->map(function (Collection $doProduto) {
            $produto = $doProduto->first()->produto;
            $saiu = -$doProduto->sum(fn (EstoqueMovimento $m) => Dinheiro::doBanco($m->quantidade));
            $resta = EstoqueFluxo::saldo($produto);
            $vencidos = $doProduto->filter(fn (EstoqueMovimento $m) => $m->lote?->vencidoEm($m->dia))->map(fn (EstoqueMovimento $m) => $m->lote)->unique('id')
                ->map(fn ($l) => ' O lote '.($l->lote ?? 'sem número').' venceu em '.$l->validade->format('d/m/Y').'.')->join('');

            return ($saiu === 100 ? 'Saiu ' : 'Saíram ').$produto->quantidade($saiu)." de {$produto->descricao} do estoque."
                .($resta < 0 ? ' O saldo ficou negativo ('.$produto->quantidade($resta).'): confira se falta lançar uma compra.' : ($resta === 100 ? ' Resta ' : ' Restam ').$produto->quantidade($resta).'.')
                .$vencidos;
        })->values()->all();

        $frases = [...$frases, ...$outras];

        return $frases === [] ? $notificacao : $notificacao->seconds(12)->body(trim($notificacao->getBody().' '.implode(' ', $frases)));
    }
}
