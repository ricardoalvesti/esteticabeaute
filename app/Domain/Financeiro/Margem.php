<?php

namespace App\Domain\Financeiro;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Estoque\ConsumoDoMapa;
use App\Domain\Estoque\Models\EstoqueMovimento;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\Models\VendaItem;
use App\Support\Dinheiro;
use Illuminate\Support\Collection;

/** Quanto sobra: o que se cobra menos o custo e a taxa da maquininha. Sem algum custo, diz qual falta em vez de inventar. */
class Margem
{
    /** @return array{custo: ?int, taxas: int, margem: ?int, percentual: ?int, faltam: list<string>} em centavos */
    public static function da(Venda $venda): array
    {
        if ($venda->cancelada_em) {
            return ['custo' => null, 'taxas' => 0, 'margem' => null, 'percentual' => null, 'faltam' => []];
        }

        $venda->loadMissing(['itens.movimentos', 'parcelas', 'recebimentos', 'atendimento']);
        $material = self::materialAplicado($venda);
        $doAtendimento = $material === null ? null
            : $venda->itens->first(fn (VendaItem $i) => $i->tipo === TipoItem::Procedimento && $i->procedimento_id === $venda->atendimento->procedimento_id);

        $custos = $venda->itens->mapWithKeys(fn (VendaItem $i) => [$i->id => self::doItem($i, $i->is($doAtendimento) ? $material : null)]);
        $faltam = $venda->itens->filter(fn (VendaItem $i) => $custos[$i->id] === null)->pluck('descricao')->unique()->values()->all();

        $taxas = $venda->recebimentos->whereNull('estornado_em')->sum(fn ($r) => Dinheiro::doBanco($r->taxa));
        $cobrado = Dinheiro::doBanco($venda->total) - $venda->parcelas->sum(fn ($p) => Dinheiro::doBanco($p->valor_dispensado));
        $custo = $faltam === [] ? $custos->sum() : null;

        return ['custo' => $custo, 'taxas' => $taxas] + self::entre($cobrado, $custo, $taxas) + ['faltam' => $faltam];
    }

    /** @return array{margem: ?int, percentual: ?int} */
    public static function entre(int $preco, ?int $custo, int $taxas = 0): array
    {
        $margem = $custo === null ? null : $preco - $custo - $taxas;

        return ['margem' => $margem, 'percentual' => $margem === null || $preco <= 0 ? null : intdiv($margem * 100, $preco)];
    }

    /** "R$ 70,00 (58%)" */
    public static function texto(array $m): string
    {
        return Dinheiro::formatar($m['margem']).($m['percentual'] === null ? '' : ' ('.$m['percentual'].'%)');
    }

    private static function doItem(VendaItem $item, ?int $material): ?int
    {
        // Produto que saiu do estoque: o que custaram os lotes usados.
        if ($item->movimentos->isNotEmpty() && ($custo = self::soma($item->movimentos)) !== null) {
            return $custo;
        }

        $unitario = $item->custo_unitario === null ? null : Dinheiro::doBanco($item->custo_unitario);

        if ($material !== null) {
            return $item->quantidade === 1 ? $material : ($unitario === null ? null : $material + ($item->quantidade - 1) * $unitario);
        }

        return $unitario === null ? null : $unitario * $item->quantidade;
    }

    /** O que saiu do estoque nos mapas do atendimento, ou null se não dá para saber tudo. */
    private static function materialAplicado(Venda $venda): ?int
    {
        if (! $venda->atendimento_id) {
            return null;
        }

        $mapas = MapaAplicacao::where('atendimento_id', $venda->atendimento_id)->get();
        $saidas = EstoqueMovimento::ativos()->whereIn('mapa_aplicacao_id', $mapas->pluck('id'))->get();

        // Só parte do material passou pelo estoque: o custo real ficaria menor do que é.
        foreach ($saidas->isEmpty() ? [] : $mapas as $mapa) {
            $consumo = ConsumoDoMapa::de($mapa);
            $saiu = $saidas->where('mapa_aplicacao_id', $mapa->id)->pluck('produto_id');

            if ($consumo['semCadastro'] !== [] || collect($consumo['linhas'])->contains(fn (array $l) => ! $saiu->contains($l['produto']->id))) {
                return null;
            }
        }

        return $saidas->isEmpty() ? null : self::soma($saidas);
    }

    private static function soma(Collection $saidas): ?int
    {
        return $saidas->contains(fn (EstoqueMovimento $m) => $m->custo === null) ? null : $saidas->sum(fn (EstoqueMovimento $m) => Dinheiro::doBanco($m->custo));
    }
}
