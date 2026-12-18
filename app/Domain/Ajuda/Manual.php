<?php

namespace App\Domain\Ajuda;

use Illuminate\Support\Str;

/**
 * Manual do usuário (Markdown em resources/ajuda) dividido em seções por título de nível 2, com busca.
 * Citações (`> **Dica:** ...`) viram caixas coloridas; "**Pergunta**" + resposta, na seção de perguntas frequentes, vira cartão.
 */
class Manual
{
    /** @var array<string, array{titulo: string, html: string, texto: string}>|null */
    private ?array $secoes = null;

    private string $intro = '';

    public function __construct(private readonly string $markdown) {}

    public static function padrao(): self
    {
        return new self((string) file_get_contents(resource_path('ajuda/manual-do-usuario.md')));
    }

    public function introducaoHtml(): string
    {
        $this->carregar();

        return self::destacar(Str::markdown($this->intro));
    }

    /** @return array<string, array{titulo: string, html: string, texto: string}> */
    public function secoes(): array
    {
        $this->carregar();

        return $this->secoes;
    }

    /** @return array<string, array{titulo: string, html: string, texto: string}> */
    public function buscar(string $termo): array
    {
        $termo = trim($termo);

        if ($termo === '') {
            return $this->secoes();
        }

        return array_filter(
            $this->secoes(),
            fn (array $s) => mb_stripos($s['titulo'].' '.$s['texto'], $termo) !== false,
        );
    }

    public static function slug(string $titulo): string
    {
        $t = mb_strtolower(str_replace(['`', '*'], '', $titulo));
        $t = preg_replace('/[^\p{L}\p{N}\s-]/u', '', $t);

        return preg_replace('/\s/u', '-', trim($t));
    }

    private static function destacar(string $html): string
    {
        return preg_replace_callback('/<blockquote>\s*(.*?)\s*<\/blockquote>/su', function (array $m) {
            $tipo = 'nota';

            if (preg_match('/^<p><strong>([^<:]+):?<\/strong>/u', $m[1], $r)) {
                $rotulo = mb_strtolower(trim($r[1]));
                $tipo = match (true) {
                    str_starts_with($rotulo, 'dica') => 'dica',
                    str_starts_with($rotulo, 'atenção') => 'atencao',
                    str_starts_with($rotulo, 'importante'), str_starts_with($rotulo, 'segurança') => 'importante',
                    default => 'nota',
                };
            }

            return '<div class="ajuda-caixa ajuda-caixa-'.$tipo.'"><div class="ajuda-caixa-corpo">'.$m[1].'</div></div>';
        }, $html);
    }

    private static function cartoesDePerguntas(string $html): string
    {
        return preg_replace_callback(
            '/<p><strong>([^\n]+?)<\/strong>\n(.*?)<\/p>/su',
            fn (array $m) => '<div class="ajuda-faq"><div class="ajuda-faq-pergunta"><span class="ajuda-faq-icone" aria-hidden="true">?</span>'
                .'<h4 class="ajuda-faq-titulo">'.$m[1].'</h4></div><div class="ajuda-faq-resposta">'.$m[2].'</div></div>',
            $html,
        );
    }

    private function carregar(): void
    {
        if ($this->secoes !== null) {
            return;
        }

        $blocos = [];
        $atual = null;
        $this->intro = '';

        foreach (preg_split('/\R/u', $this->markdown) as $linha) {
            if (preg_match('/^## (.+)$/u', $linha, $m)) {
                $atual = trim($m[1]);
                $blocos[$atual] = [];

                continue;
            }

            if ($atual === null) {
                $this->intro .= preg_replace('/^# .*/u', '', $linha)."\n";
            } else {
                $blocos[$atual][] = $linha;
            }
        }

        $this->secoes = [];

        foreach ($blocos as $titulo => $linhas) {
            $html = self::destacar(Str::markdown(trim(implode("\n", $linhas))));

            if (str_contains($titulo, 'Perguntas frequentes')) {
                $html = self::cartoesDePerguntas($html);
            }

            $this->secoes[self::slug($titulo)] = [
                'titulo' => $titulo,
                'html' => $html,
                'texto' => strip_tags($html),
            ];
        }
    }
}
