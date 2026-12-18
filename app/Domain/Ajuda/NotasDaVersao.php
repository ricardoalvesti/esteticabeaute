<?php

namespace App\Domain\Ajuda;

use Illuminate\Support\Str;

/**
 * Notas da versão (Markdown em resources/ajuda/notas-da-versao.md). Cada `## X.Y.Z — dd/mm/aaaa` é uma versão,
 * da mais nova para a mais antiga. A versão do sistema é a primeira do arquivo: não há outro lugar para atualizar.
 */
class NotasDaVersao
{
    /** @var list<array{numero: string, data: string, md: string}>|null */
    private ?array $versoes = null;

    private static ?self $compartilhada = null;

    private static int $mtime = 0;

    /** @var array<string, string> html já renderizado, por número da versão */
    private array $html = [];

    private string $intro = '';

    public function __construct(private readonly string $markdown) {}

    public static function padrao(): self
    {
        $arquivo = resource_path('ajuda/notas-da-versao.md');
        $mtime = (int) @filemtime($arquivo);

        if (self::$compartilhada === null || self::$mtime !== $mtime) {
            self::$compartilhada = new self((string) file_get_contents($arquivo));
            self::$mtime = $mtime;
        }

        return self::$compartilhada;
    }

    /** @return array{numero: string, data: string}|null */
    public function atual(): ?array
    {
        $v = $this->indice()[0] ?? null;

        return $v ? ['numero' => $v['numero'], 'data' => $v['data']] : null;
    }

    /**
     * Títulos curtos das novidades da versão atual (o trecho em negrito no começo de cada item), para a tela de entrada.
     *
     * @return list<string>
     */
    public function destaquesAtual(int $max = 4): array
    {
        $md = $this->indice()[0]['md'] ?? '';

        if (! preg_match_all('/^- \*\*(.+?)\*\*/mu', $md, $m)) {
            return [];
        }

        return array_slice(array_map(fn (string $t) => rtrim(trim($t), '.:'), $m[1]), 0, $max);
    }

    /** @return list<array{numero: string, data: string, md: string}> */
    public function indice(): array
    {
        $this->carregar();

        return $this->versoes;
    }

    /** Texto de apresentação que vem antes da primeira versão (sem o título do arquivo). */
    public function introducao(): string
    {
        $this->carregar();

        return $this->intro;
    }

    /** HTML de uma versão, renderizado só quando pedido. */
    public function html(string $numero): string
    {
        if (! isset($this->html[$numero])) {
            $md = collect($this->indice())->firstWhere('numero', $numero)['md'] ?? '';
            $this->html[$numero] = Str::markdown($md);
        }

        return $this->html[$numero];
    }

    /** @return list<array{numero: string, data: string, html: string}> */
    public function versoes(): array
    {
        return array_map(
            fn (array $v) => ['numero' => $v['numero'], 'data' => $v['data'], 'html' => $this->html($v['numero'])],
            $this->indice(),
        );
    }

    private function carregar(): void
    {
        if ($this->versoes !== null) {
            return;
        }

        $this->versoes = [];
        $this->intro = '';
        $atual = null;
        $corpo = [];

        $fechar = function () use (&$atual, &$corpo): void {
            if ($atual !== null) {
                $this->versoes[] = $atual + ['md' => trim(implode("\n", $corpo))];
            }
        };

        foreach (preg_split('/\R/u', $this->markdown) as $linha) {
            if (preg_match('/^## (\d+\.\d+\.\d+)\s*[—–-]\s*(\d{2}\/\d{2}\/\d{4})\s*$/u', $linha, $m)) {
                $fechar();
                $atual = ['numero' => $m[1], 'data' => $m[2]];
                $corpo = [];

                continue;
            }

            if ($atual !== null) {
                $corpo[] = $linha;
            } else {
                $this->intro .= preg_replace('/^# .*/u', '', $linha)."\n";
            }
        }

        $fechar();
    }
}
