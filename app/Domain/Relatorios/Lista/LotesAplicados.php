<?php

namespace App\Domain\Relatorios\Lista;

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Aplicacao\Diluicao;
use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Estoque\ConsumoDoMapa;
use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Definicao;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\TipoColuna;
use App\Models\User;
use Filament\Support\Icons\Heroicon;

class LotesAplicados implements Definicao
{
    private const SEM = 'Não informado';

    public function titulo(): string
    {
        return 'Produtos e lotes aplicados';
    }

    public function descricao(): string
    {
        return 'Que lote foi usado em cada paciente. Útil em recolhimento ou fiscalização.';
    }

    public function assunto(): string
    {
        return 'Segurança';
    }

    public function icone(): Heroicon
    {
        return Heroicon::OutlinedBeaker;
    }

    public function usaPeriodo(): bool
    {
        return true;
    }

    public function usaProfissional(): bool
    {
        return false;
    }

    public function pode(User $u): bool
    {
        return in_array($u->papel, [PapelUsuario::Admin, PapelUsuario::Profissional], true);
    }

    public function dados(Filtro $f, User $u): Dados
    {
        $colunas = [
            new Coluna('paciente', 'Paciente', TipoColuna::Paciente),
            new Coluna('data', 'Data', TipoColuna::Data),
            new Coluna('produto', 'Produto'),
            new Coluna('lote', 'Lote'),
            new Coluna('validade', 'Validade'),
            new Coluna('quantidade', 'Quantidade'),
        ];

        $linhas = MapaAplicacao::query()->with(['paciente', 'ficha' => fn ($query) => $query->withTrashed()])
            ->whereBetween('aplicada_em', [$f->de->toDateString(), $f->ate->toDateString()])
            ->when($u->papel === PapelUsuario::Profissional, fn ($query) => $query->where('profissional_id', $u->id))
            ->orderByDesc('aplicada_em')->orderByDesc('id')->get()
            ->toBase()->flatMap($this->linhas(...));
        $linhas = Dados::buscar($linhas, $colunas, $f->busca);

        return new Dados($colunas, $linhas, [
            ['Aplicações', (string) $linhas->unique('mapa_id')->count()],
            ['Lotes diferentes', (string) $linhas->where('lote', '!=', self::SEM)
                ->unique(fn (array $l) => ConsumoDoMapa::chave($l['produto']).'|'.ConsumoDoMapa::chave($l['lote']))->count()],
        ], 'Vem do que foi anotado nos mapas de aplicação. Quando o mesmo produto tem mais de um lote no mapa, a quantidade fica em branco, porque não dá para saber quanto saiu de cada um.');
    }

    /** Uma linha por lote anotado, e uma por produto aplicado sem lote: nada do que foi aplicado some. */
    private function linhas(MapaAplicacao $mapa): array
    {
        $copia = $mapa->ficha?->copia_modelo ?? [];
        $etiquetas = $mapa->usaRastreio($copia) ? $mapa->rastreio['etiquetas'] ?? [] : [];
        $lotes = [];

        foreach ([...$etiquetas, ['produto' => $mapa->produto, 'lote' => $mapa->lote, 'validade' => $mapa->validade?->format('d/m/Y')]] as $e) {
            $produto = ConsumoDoMapa::chave((string) $e['produto']);
            $lote = ConsumoDoMapa::chave((string) $e['lote']);
            $repetido = collect($lotes)->contains(fn (array $l) => ($lote === '' || $l['chaveLote'] === $lote) && ($produto === '' || $l['chave'] === $produto));

            if (($produto !== '' || $lote !== '') && ! $repetido) {
                $lotes[] = ['chave' => $produto, 'chaveLote' => $lote, 'produto' => $e['produto'], 'lote' => $e['lote'], 'validade' => (string) $e['validade']];
            }
        }

        $usos = array_filter(ConsumoDoMapa::porNome($mapa, $copia), fn (array $uso) => $uso['quantidade'] > 0);
        $porProduto = array_count_values(array_column($lotes, 'chave'));

        foreach (array_diff_key($usos, $porProduto) as $chave => $uso) {
            $lotes[] = ['chave' => (string) $chave, 'produto' => $uso['texto'], 'lote' => null, 'validade' => ''];
        }

        return array_map(fn (array $l) => [
            'mapa_id' => $mapa->id,
            'paciente' => $mapa->paciente->nome,
            'data' => $mapa->aplicada_em,
            'produto' => trim((string) $l['produto']) ?: self::SEM,
            'lote' => trim((string) $l['lote']) ?: self::SEM,
            'validade' => $l['validade'],
            'quantidade' => isset($usos[$l['chave']]) && ($porProduto[$l['chave']] ?? 1) === 1 ? $this->quantidade($usos[$l['chave']]['quantidade'], $mapa->unidade) : null,
        ], $lotes);
    }

    private function quantidade(float $n, string $unidade): string
    {
        return Diluicao::formatar($n).' '.($unidade === 'frasco' && $n !== 1.0 ? 'frascos' : $unidade);
    }
}
