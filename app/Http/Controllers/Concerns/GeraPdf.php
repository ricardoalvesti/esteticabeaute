<?php

namespace App\Http\Controllers\Concerns;

use App\Support\ConversorPdf;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

trait GeraPdf
{
    private function pdfDe(string $html, string $nome): Response
    {
        try {
            $pdf = ConversorPdf::deHtml($html);
        } catch (RuntimeException $e) {
            report($e);
            abort(502, 'Não foi possível gerar o PDF agora. Tente novamente.');
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nome.'"',
        ]);
    }
}
