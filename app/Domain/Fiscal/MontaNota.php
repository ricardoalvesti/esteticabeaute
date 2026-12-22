<?php

namespace App\Domain\Fiscal;

use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\Models\VendaItem;
use App\Domain\Financeiro\TipoItem;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Support\Dinheiro;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Da venda para a nota: quem é o tomador, quais itens entram e com que valor. */
class MontaNota
{
    /** @return Collection<int, VendaItem> os itens da venda que vão nesta nota */
    public static function itensDe(Venda $venda, TipoNota $tipo): Collection
    {
        return $venda->itens->filter(fn (VendaItem $i) => TipoNota::de($i->tipo) === $tipo)->values();
    }

    /** @return list<TipoNota> as notas que esta venda pede */
    public static function tipos(Venda $venda): array
    {
        return array_values(array_filter(TipoNota::cases(), fn (TipoNota $t) => self::valores($venda, $t)->sum() > 0));
    }

    /**
     * Centavos de cada item já com o desconto da venda repartido. As partes somam o total da venda,
     * então a soma das duas notas bate com o que foi cobrado.
     *
     * @return Collection<int, int> por id do item
     */
    public static function valores(Venda $venda, TipoNota $tipo): Collection
    {
        $total = Dinheiro::doBanco($venda->total);
        $subtotal = max(1, Dinheiro::doBanco($venda->subtotal));
        $acumulado = 0;
        $anterior = 0;

        return $venda->itens->mapWithKeys(function (VendaItem $item) use ($total, $subtotal, &$acumulado, &$anterior) {
            $acumulado += Dinheiro::doBanco($item->total);
            $ate = (int) bcdiv(bcmul((string) $acumulado, (string) $total), (string) $subtotal);
            [$parte, $anterior] = [$ate - $anterior, $ate];

            return [$item->id => $parte];
        })->only(self::itensDe($venda, $tipo)->pluck('id')->all());
    }

    /** O cadastro de onde saem os códigos fiscais de um item; no pacote, o primeiro procedimento. */
    public static function cadastros(VendaItem $item): Collection
    {
        $cadastro = $item->tipo->modelo()::query()->find($item->{$item->tipo->value.'_id'});

        if ($item->tipo !== TipoItem::Pacote) {
            return collect([$cadastro])->filter();
        }

        return $cadastro ? $cadastro->itens()->with('procedimento')->get()->pluck('procedimento')->filter()->values() : collect();
    }

    /** Quem emite, como estava no dia: mudar a configuração não reescreve notas antigas. */
    public static function emitente(ConfiguracaoFiscal $config): array
    {
        return $config->only(['razao_social', 'cnpj', 'inscricao_municipal', 'inscricao_estadual', 'regime',
            'logradouro', 'numero', 'complemento', 'bairro', 'municipio', 'codigo_ibge', 'uf', 'cep']);
    }

    /** @return array<string, ?string> */
    public static function tomador(Venda $venda): array
    {
        return $venda->paciente->only(['nome', 'cpf', 'email', 'logradouro', 'numero', 'complemento', 'bairro', 'municipio', 'codigo_ibge', 'uf', 'cep']);
    }

    /** @return list<array<string, mixed>> */
    public static function itens(Venda $venda, TipoNota $tipo, ConfiguracaoFiscal $config): array
    {
        $valores = self::valores($venda, $tipo);

        return self::itensDe($venda, $tipo)
            ->filter(fn (VendaItem $i) => $valores[$i->id] > 0)
            ->map(function (VendaItem $item) use ($tipo, $valores, $config) {
                /** @var Model $cadastro */
                $cadastro = self::cadastros($item)->first();
                $codigos = $tipo === TipoNota::Nfse
                    ? ['codigo_servico', 'nbs', 'aliquota_iss', 'cst_ibs_cbs', 'classificacao_ibs_cbs']
                    : ['ncm', 'cfop', 'csosn', 'origem', 'cst_ibs_cbs', 'classificacao_ibs_cbs'];
                $dados = $cadastro->only($codigos);

                if ($tipo === TipoNota::Nfse) {
                    $dados['aliquota_iss'] ??= $config->aliquota_iss;
                }

                return ['descricao' => $item->descricao, 'quantidade' => $item->quantidade, 'total' => $valores[$item->id]] + $dados;
            })->values()->all();
    }
}
