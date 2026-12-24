<?php

namespace App\Domain\Relatorios\Exportar;

use App\Domain\Relatorios\Dados;
use App\Support\ConversorPdf;

class ArquivoPdf
{
    /** Acima disso o PDF fica pesado e difícil de ler: melhor o Excel. */
    public const LIMITE = 1000;

    /**
     * @param  array{conta: \App\Domain\Contas\Models\Conta, titulo: string, periodo: string, filtros: string}  $cabecalho
     *
     * @throws \RuntimeException se o conversor falhar
     */
    public static function gerar(Dados $d, array $cabecalho): string
    {
        return ConversorPdf::deHtml(view('pdf.relatorio', $cabecalho + ['dados' => $d, 'colunas' => $d->colunasDeArquivo(), 'totais' => $d->linhas->isEmpty() ? [] : $d->totais()])->render());
    }
}
