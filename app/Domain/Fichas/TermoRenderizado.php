<?php

namespace App\Domain\Fichas;

use App\Domain\Fichas\Models\Ficha;
use App\Support\Fuso;

/** Os textos da ficha com os marcadores preenchidos. Depois de assinada, vale a cópia aceita. */
class TermoRenderizado
{
    /** @return array{paciente: string, produto: ?string, imagem: ?string, profissional: string, revogacao: string} */
    public static function de(Ficha $ficha): array
    {
        $c = $ficha->copia_modelo;
        $aceito = $c['texto_aceito'] ?? null;

        $marcadores = [
            '{opcao_descricao}' => self::opcao($ficha),
            '{procedimento}' => mb_strtolower($ficha->nome()),
            '{data_assinatura}' => Fuso::local($ficha->assinada_em)?->format('d/m/Y') ?? '____/____/______',
        ];

        if ($aceito) {
            // A data da revogação só existe depois da assinatura, por isso é preenchida na leitura.
            return array_map(fn (?string $t) => $t === null ? null : strtr($t, ['{data_assinatura}' => $marcadores['{data_assinatura}']]), $aceito);
        }

        $produto = $ficha->produto_informado ?? [];
        $preencher = fn (?string $t) => filled($t) ? strtr($t, $marcadores) : null;

        return [
            'paciente' => (string) $preencher($c['termo_paciente'] ?? ''),
            'produto' => filled($produto['lote'] ?? null) && filled($produto['validade'] ?? null) ? $preencher($c['termo_produto'] ?? null) : null,
            'imagem' => $preencher($c['termo_imagem'] ?? null),
            'profissional' => (string) $preencher($c['termo_profissional'] ?? ''),
            'revogacao' => (string) ($c['termo_revogacao'] ?? ''),
        ];
    }

    /** A substância escolhida; sem escolha, todas com um espaço para marcar no papel. */
    private static function opcao(Ficha $ficha): string
    {
        $opcoes = collect($ficha->copia_modelo['opcoes'] ?? []);
        $escolhida = $opcoes->firstWhere('nome', $ficha->opcao);

        if ($escolhida) {
            return $escolhida['descricao'] ?: $escolhida['nome'];
        }

        return $opcoes->map(fn ($o) => '(    ) '.($o['descricao'] ?: $o['nome']))->implode("\n- ");
    }
}
