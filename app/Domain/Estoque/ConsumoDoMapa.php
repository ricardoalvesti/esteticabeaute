<?php

namespace App\Domain\Estoque;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Produtos\Models\Produto;
use Illuminate\Support\Collection;

/**
 * O que um mapa gastou, por produto e lote. O mapa guarda o produto como texto: só vale o que bate com o cadastro,
 * na mesma unidade. Na dúvida, não adivinha: devolve em `semCadastro` para a tela avisar.
 */
class ConsumoDoMapa
{
    public const REGIAO_SEM_PRODUTO = 'região sem produto';

    /** @return array{linhas: list<array{produto: Produto, lote: ?string, quantidade: int}>, semCadastro: list<string>} quantidade em centésimos */
    public static function de(MapaAplicacao $mapa): array
    {
        $produtos = Produto::with('marca')->get();
        $linhas = $sem = [];

        foreach (self::porNome($mapa) as $nome => $uso) {
            $produto = $nome === '' ? null : self::achar($produtos, (string) $nome, $mapa->unidade);
            $quantidade = (int) round($uso['quantidade'] * 100);

            if ($quantidade <= 0) {
                continue;
            }

            if (! $produto) {
                $sem[] = $nome === '' ? self::REGIAO_SEM_PRODUTO : $uso['texto'];

                continue;
            }

            // Em sessões o mapa conta embalagens; o saldo é na unidade do produto.
            $quantidade = $mapa->unidade === 'frasco' ? (int) round($uso['quantidade'] * $produto->conteudoCentesimos()) : $quantidade;
            $linhas[$produto->id] ??= ['produto' => $produto, 'lote' => $uso['lote'], 'quantidade' => 0];
            $linhas[$produto->id]['quantidade'] += $quantidade;
        }

        return ['linhas' => array_values($linhas), 'semCadastro' => $sem];
    }

    /** O produto do cadastro com este nome ("Descrição · Marca" ou só a descrição, se não houver outra igual). */
    public static function achar(Collection $produtos, string $nome, string $unidade): ?Produto
    {
        $nome = self::chave($nome);
        $daUnidade = $produtos->filter(fn (Produto $p) => $unidade === 'frasco' ? $p->unidade !== 'un' : $p->unidade === $unidade);
        $rotulo = $daUnidade->filter(fn (Produto $p) => self::chave($p->rotulo()) === $nome);
        $descricao = $daUnidade->filter(fn (Produto $p) => self::chave($p->descricao) === $nome);
        $sozinho = fn (Collection $c) => $c->count() === 1 ? $c->first() : null;

        return $sozinho($rotulo) ?? $sozinho($descricao);
    }

    /** @return array<string, array{texto: string, lote: ?string, quantidade: float}> por nome normalizado; '' = não dá para saber */
    public static function porNome(MapaAplicacao $mapa, ?array $copia = null): array
    {
        $r = $mapa->rastreio ?? [];
        $etiquetas = $mapa->usaRastreio($copia) ? collect($r['etiquetas'] ?? [])->filter(fn ($e) => filled($e['produto'] ?? null)) : collect();
        $nomes = $etiquetas->map(fn ($e) => self::chave($e['produto']))->unique();
        // Com dois produtos nas etiquetas, a região sem produto escrito pode ser de qualquer um.
        $padrao = $nomes->count() > 1 ? '' : (string) ($mapa->produto ?: ($etiquetas->first()['produto'] ?? ''));
        $usos = [];

        $somar = function (string $texto, float $quantidade) use (&$usos, $mapa, $etiquetas) {
            $chave = self::chave($texto);

            if (! isset($usos[$chave])) {
                $lotes = $etiquetas->filter(fn ($e) => self::chave($e['produto']) === $chave)->pluck('lote')->filter()->unique();
                $doTopo = $mapa->produto && self::chave($mapa->produto) === $chave ? $mapa->lote : null;
                $usos[$chave] = ['texto' => $texto, 'lote' => match ($lotes->count()) {
                    0 => $doTopo, 1 => $lotes->first(), default => null
                }, 'quantidade' => 0.0];
            }

            $usos[$chave]['quantidade'] += $quantidade;
        };

        if ($mapa->unidade === 'frasco') {
            $somar($padrao, (float) $mapa->total_unidades);

            return $usos;
        }

        foreach ($mapa->pontos ?? [] as $p) {
            $somar((string) (($r['produtos'][$p['r']] ?? '') ?: $padrao), (float) $p['u']);
        }

        foreach ($r['extras'] ?? [] as $e) {
            $somar((string) (($e['produto'] ?? '') ?: $padrao), (float) ($e['qtd'] ?? 0));
        }

        return $usos;
    }

    public static function chave(string $nome): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $nome)));
    }
}
