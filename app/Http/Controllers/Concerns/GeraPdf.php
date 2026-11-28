<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

trait GeraPdf
{
    /** Converte o HTML em PDF A4 pelo Gotenberg. */
    private function pdfDe(string $html, string $nome): Response
    {
        $resposta = Http::timeout(30)
            ->attach('files', $html, 'index.html')
            ->post(rtrim((string) env('GOTENBERG_URL', 'http://gotenberg:3000'), '/').'/forms/chromium/convert/html', [
                'paperWidth' => '8.27', 'paperHeight' => '11.7',
                'marginTop' => '0.6', 'marginBottom' => '0.6', 'marginLeft' => '0.7', 'marginRight' => '0.7',
            ]);

        abort_unless($resposta->successful(), 502, 'Não foi possível gerar o PDF agora. Tente novamente.');

        return response($resposta->body(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nome.'"',
        ]);
    }
}
