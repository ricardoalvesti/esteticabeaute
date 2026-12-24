<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Converte HTML em PDF A4 pelo Gotenberg, com o rodapé padrão (quem imprimiu, quando e a página) em todas as folhas. */
class ConversorPdf
{
    /** @throws RuntimeException se o conversor falhar ou estiver fora do ar */
    public static function deHtml(string $html): string
    {
        try {
            $resposta = Http::timeout(30)
                ->attach('files', $html, 'index.html')
                ->attach('files', view('pdf.partials.rodape')->render(), 'footer.html')
                ->post(rtrim((string) env('GOTENBERG_URL', 'http://gotenberg:3000'), '/').'/forms/chromium/convert/html', [
                    'paperWidth' => '8.27', 'paperHeight' => '11.7',
                    'marginTop' => '0.6', 'marginBottom' => '0.8', 'marginLeft' => '0.7', 'marginRight' => '0.7',
                ]);
        } catch (ConnectionException $e) {
            throw new RuntimeException('O conversor de PDF não respondeu.', previous: $e);
        }

        return $resposta->successful() ? $resposta->body() : throw new RuntimeException('O conversor de PDF recusou o documento.');
    }
}
