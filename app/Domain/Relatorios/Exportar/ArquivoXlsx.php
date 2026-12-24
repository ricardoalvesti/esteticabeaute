<?php

namespace App\Domain\Relatorios\Exportar;

use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\TipoColuna;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/** Planilha do Excel com valores e datas de verdade, para somar e filtrar. Texto digitado entra sempre como texto. */
class ArquivoXlsx
{
    public static function gerar(Dados $d, string $titulo): string
    {
        $arquivo = tempnam(sys_get_temp_dir(), 'relatorio');

        try {
            self::escrever($arquivo, $d, $titulo);

            return (string) file_get_contents($arquivo);
        } finally {
            @unlink($arquivo);
        }
    }

    private static function escrever(string $arquivo, Dados $d, string $titulo): void
    {
        $colunas = $d->colunasDeArquivo();
        $negrito = (new Style)->setFontBold();
        $formatos = [
            TipoColuna::Dinheiro->name => (new Style)->setFormat('#,##0.00'),
            TipoColuna::Data->name => (new Style)->setFormat('dd/mm/yyyy'),
            TipoColuna::DataHora->name => (new Style)->setFormat('dd/mm/yyyy hh:mm'),
        ];

        $opcoes = new Options;

        foreach ($colunas as $i => $c) {
            $opcoes->setColumnWidth(match ($c->tipo) {
                TipoColuna::Paciente, TipoColuna::Texto => 30,
                TipoColuna::DataHora => 18,
                default => 16,
            }, $i + 1);
        }

        $escritor = new Writer($opcoes);
        $escritor->openToFile($arquivo);
        // O Excel não aceita estes sinais nem mais de 31 letras no nome da aba.
        $escritor->getCurrentSheet()->setName(trim(mb_substr(str_replace(['\\', '/', '?', '*', ':', '[', ']', "'"], ' ', $titulo), 0, 31)));
        $escritor->addRow(new Row(array_map(fn (Coluna $c) => new Cell\StringCell($c->titulo, null), $colunas), $negrito));

        foreach ($d->linhas as $linha) {
            $escritor->addRow(new Row(array_map(fn (Coluna $c) => self::celula($c, $linha[$c->chave] ?? null, $formatos[$c->tipo->name] ?? null), $colunas)));
        }

        if (($totais = $d->totais()) && $d->linhas->isNotEmpty()) {
            $escritor->addRow(new Row(array_map(
                fn (Coluna $c, int $i) => $i === 0 ? new Cell\StringCell('Total', null) : self::celula($c, $totais[$c->chave] ?? null, $formatos[$c->tipo->name] ?? null),
                $colunas, array_keys($colunas),
            ), $negrito));
        }

        $escritor->close();
    }

    private static function celula(Coluna $c, mixed $valor, ?Style $formato): Cell
    {
        return match (true) {
            $valor === null => new Cell\EmptyCell(null, null),
            $c->tipo === TipoColuna::Dinheiro => new Cell\NumericCell($valor / 100, $formato),
            $c->tipo === TipoColuna::Numero => new Cell\NumericCell($valor, null),
            $c->tipo === TipoColuna::Data, $c->tipo === TipoColuna::DataHora => new Cell\DateTimeCell($valor, $formato),
            default => new Cell\StringCell((string) $valor, null),
        };
    }
}
