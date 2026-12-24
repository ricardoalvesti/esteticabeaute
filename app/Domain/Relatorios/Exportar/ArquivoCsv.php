<?php

namespace App\Domain\Relatorios\Exportar;

use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\TipoColuna;
use App\Support\CsvSeguro;
use App\Support\Dinheiro;

/** CSV no formato que o Excel em português abre: ponto e vírgula, vírgula decimal e UTF-8 com BOM. */
class ArquivoCsv
{
    public static function gerar(Dados $d): string
    {
        $colunas = $d->colunasDeArquivo();
        $celula = fn (Coluna $c, mixed $valor) => $c->tipo === TipoColuna::Dinheiro && $valor !== null ? Dinheiro::paraCampo($valor) : $c->texto($valor);

        $saida = fopen('php://temp', 'w+');
        fwrite($saida, "\xEF\xBB\xBF");
        $gravar = fn (array $linha) => fputcsv($saida, array_map(CsvSeguro::texto(...), $linha), ';', '"', '');

        $gravar(array_map(fn (Coluna $c) => $c->titulo, $colunas));

        foreach ($d->linhas as $linha) {
            $gravar(array_map(fn (Coluna $c) => $celula($c, $linha[$c->chave] ?? null), $colunas));
        }

        if (($totais = $d->totais()) && $d->linhas->isNotEmpty()) {
            $gravar(array_map(fn (Coluna $c, int $i) => $i === 0 ? 'Total' : $celula($c, $totais[$c->chave] ?? null), $colunas, array_keys($colunas)));
        }

        rewind($saida);

        return tap((string) stream_get_contents($saida), fn () => fclose($saida));
    }
}
