<?php

namespace App\Domain\Relatorios\Lista;

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Definicao;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\ProcedimentosExecutados;
use App\Domain\Relatorios\TipoColuna;
use App\Models\User;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

class Procedimentos implements Definicao
{
    public function titulo(): string
    {
        return 'Procedimentos mais feitos';
    }

    public function descricao(): string
    {
        return 'O que mais sai na clínica e quanto rende.';
    }

    public function assunto(): string
    {
        return 'Atendimentos';
    }

    public function icone(): Heroicon
    {
        return Heroicon::OutlinedChartBar;
    }

    public function usaPeriodo(): bool
    {
        return true;
    }

    public function usaProfissional(): bool
    {
        return true;
    }

    public function pode(User $u): bool
    {
        return $u->ehAdmin() || $u->papel === PapelUsuario::Profissional;
    }

    public function dados(Filtro $f, User $u): Dados
    {
        $comValor = ProcedimentosExecutados::mostraValor($u);
        $colunas = [
            new Coluna('procedimento', 'Procedimento'),
            new Coluna('barra', '', TipoColuna::Barra),
            new Coluna('quantidade', 'Quantidade', TipoColuna::Numero, soma: true),
            ...($comValor ? [new Coluna('medio', 'Valor médio', TipoColuna::Dinheiro), new Coluna('valor', 'Valor', TipoColuna::Dinheiro, soma: true)] : []),
        ];

        $linhas = ProcedimentosExecutados::de($f, $u)
            ->groupBy(fn (array $l) => $l['procedimento_id'] ?? $l['procedimento'])
            ->map(function (Collection $feitos) use ($comValor) {
                $quantidade = $feitos->sum('quantidade');
                $valor = $feitos->sum('valor');

                return ['procedimento' => $feitos->first()['procedimento'], 'quantidade' => $quantidade]
                    + ($comValor ? ['medio' => intdiv($valor, $quantidade), 'valor' => $valor] : []);
            })
            ->sortBy([[$comValor ? 'valor' : 'quantidade', 'desc'], ['quantidade', 'desc'], ['procedimento', 'asc']])->values();
        $linhas = Dados::comBarra(Dados::buscar($linhas, $colunas, $f->busca), $comValor ? 'valor' : 'quantidade');
        $campeao = $linhas->sortByDesc('quantidade')->first();

        return new Dados($colunas, $linhas, [
            ['Procedimentos feitos', (string) $linhas->sum('quantidade')],
            ...($campeao ? [['Mais feito', $campeao['procedimento']]] : []),
        ]);
    }
}
