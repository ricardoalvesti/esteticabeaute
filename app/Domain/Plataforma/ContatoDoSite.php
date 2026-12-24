<?php

namespace App\Domain\Plataforma;

use App\Domain\Plataforma\Models\ConfiguracaoPlataforma;

/** O WhatsApp do botão "Fale conosco" da página inicial. O backoffice define o número e a mensagem. */
class ContatoDoSite
{
    public const MENSAGEM_PADRAO = 'Olá! Gostaria de mais informações sobre o Harmonisys';

    private const NUMERO = 'site_whatsapp';

    private const MENSAGEM = 'site_whatsapp_mensagem';

    private function __construct(public readonly ?string $numero, public readonly string $mensagem) {}

    public static function atual(): self
    {
        $valores = ConfiguracaoPlataforma::query()->whereIn('chave', [self::NUMERO, self::MENSAGEM])->pluck('valor', 'chave');

        return new self($valores[self::NUMERO] ?? null, ($valores[self::MENSAGEM] ?? null) ?: self::MENSAGEM_PADRAO);
    }

    public static function gravar(?string $numero, ?string $mensagem): void
    {
        ConfiguracaoPlataforma::gravar(self::NUMERO, self::limpar($numero));
        ConfiguracaoPlataforma::gravar(self::MENSAGEM, trim((string) $mensagem) ?: null);
    }

    /** DDD e número, só dígitos, sem o 55. Null se não for um telefone brasileiro completo. */
    public static function limpar(?string $numero): ?string
    {
        $d = ltrim((string) preg_replace('/\D/', '', (string) $numero), '0');

        if (strlen($d) > 11 && str_starts_with($d, '55')) {
            $d = ltrim(substr($d, 2), '0');
        }

        return preg_match('/^[1-9]{2}(9\d{8}|[2-5]\d{7})$/', $d) ? $d : null;
    }

    public function numeroFormatado(): ?string
    {
        return $this->numero ? preg_replace('/^(\d{2})(\d{4,5})(\d{4})$/', '($1) $2-$3', $this->numero) : null;
    }

    /** Link que abre a conversa com a mensagem pronta, ou null enquanto não há número. */
    public function link(): ?string
    {
        return $this->numero ? "https://wa.me/55{$this->numero}?text=".rawurlencode($this->mensagem) : null;
    }
}
