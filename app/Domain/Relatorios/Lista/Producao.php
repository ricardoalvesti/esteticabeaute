<?php

namespace App\Domain\Relatorios\Lista;

use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Definicao;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\ProcedimentosExecutados;
use App\Domain\Relatorios\TipoColuna;
use App\Models\User;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

class Producao implements Definicao
{
    public function titulo(): string
    {
        return 'Produção por profissional';
    }

    public function descricao(): string
    {
        return 'Atendimentos e valores de cada pessoa da equipe.';
    }

    public function assunto(): string
    {
        return 'Dinheiro';
    }

    public function icone(): Heroicon
    {
        return Heroicon::OutlinedUserGroup;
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
        return PermissoesFinanceiro::administra($u);
    }

    public function dados(Filtro $f, User $u): Dados
    {
        $colunas = [
            new Coluna('profissional', 'Profissional'),
            new Coluna('barra', '', TipoColuna::Barra),
            new Coluna('atendimentos', 'Atendimentos', TipoColuna::Numero),
            new Coluna('pacientes', 'Pacientes', TipoColuna::Numero),
            new Coluna('valor', 'Valor', TipoColuna::Dinheiro, soma: true),
        ];

        $feitos = ProcedimentosExecutados::de($f, $u);
        $linhas = $feitos->groupBy(fn (array $l) => $l['profissional_id'] ?? 0)
            ->map(fn (Collection $dele) => [
                'profissional_id' => $dele->first()['profissional_id'],
                'profissional' => $dele->first()['profissional'],
                'atendimentos' => $dele->unique('atendimento_id')->count(),
                'pacientes' => $dele->unique('paciente_id')->count(),
                'valor' => $dele->sum('valor'),
            ])
            ->sortBy([['valor', 'desc'], ['atendimentos', 'desc'], ['profissional', 'asc']])->values();
        $linhas = Dados::comBarra(Dados::buscar($linhas, $colunas, $f->busca), 'valor');

        return new Dados($colunas, $linhas, [
            // Um atendimento feito por duas pessoas conta uma vez aqui, e uma vez para cada na tabela.
            ['Atendimentos', (string) $feitos->whereIn('profissional_id', $linhas->pluck('profissional_id'))->unique('atendimento_id')->count()],
            Dados::emReais('Valor dos procedimentos', $linhas->sum('valor')),
        ], 'O valor é o que foi cobrado pelos procedimentos, já com desconto. Não é a comissão nem o dinheiro recebido.');
    }
}
