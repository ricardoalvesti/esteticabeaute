<?php

namespace App\Domain\Financeiro;

use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Financeiro\Models\Recebimento;
use App\Support\Dinheiro;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** As entradas e saídas do período para o contador, no formato que o Excel em português abre. Sem nome de paciente. */
class ExportaResultado
{
    public static function nome(Carbon $de, Carbon $ate): string
    {
        return 'resultado-'.$de->toDateString().'-a-'.$ate->toDateString().'.csv';
    }

    public static function csv(Carbon $de, Carbon $ate): StreamedResponse
    {
        // Monta antes de responder: a clínica atual vale durante a requisição, não durante o envio.
        $linhas = self::linhas($de, $ate);

        return response()->streamDownload(function () use ($linhas) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF");
            fwrite($saida, "Data;Tipo;Descrição;Categoria;Forma;Valor;Taxa;Líquido\n");

            foreach ($linhas as $linha) {
                fputcsv($saida, array_map(self::seguro(...), $linha), ';', '"', '');
            }

            fclose($saida);
        }, self::nome($de, $ate), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return list<list<string>> */
    private static function linhas(Carbon $de, Carbon $ate): array
    {
        $entradas = Resultado::entradas($de, $ate)->with(['forma', 'parcela.venda'])->get()->map(function (Recebimento $r) {
            $valor = Dinheiro::doBanco($r->valor);
            $taxa = Dinheiro::doBanco($r->taxa);

            return [$r->recebido_em, ['Entrada', 'Venda nº '.$r->parcela->venda->numero, '', $r->forma->nome, Dinheiro::paraCampo($valor), Dinheiro::paraCampo($taxa), Dinheiro::paraCampo($valor - $taxa)]];
        });

        $saidas = Resultado::saidas($de, $ate)->with(['forma', 'categoria'])->get()->map(function (Despesa $d) {
            $valor = Dinheiro::paraCampo(Dinheiro::doBanco($d->valor_pago));

            return [$d->pago_em, ['Saída', $d->descricao, $d->categoria->nome, $d->forma?->nome ?? '', $valor, '0,00', $valor]];
        });

        return collect([...$entradas, ...$saidas])->sortBy(fn (array $l) => $l[0]->toDateString())
            ->map(fn (array $l) => [$l[0]->format('d/m/Y'), ...$l[1]])->values()->all();
    }

    /** Texto digitado não pode virar fórmula na planilha. */
    private static function seguro(string $texto): string
    {
        return preg_match('/^[=+\-@\t\r]/', $texto) && ! preg_match('/^-?[\d.]+,\d{2}$/', $texto) ? "'".$texto : $texto;
    }
}
