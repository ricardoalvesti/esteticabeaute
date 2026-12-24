<?php

namespace App\Domain\Relatorios\Lista;

use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Definicao;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\ProcedimentosExecutados;
use App\Domain\Relatorios\TipoColuna;
use App\Models\User;
use App\Support\Dinheiro;
use Filament\Support\Icons\Heroicon;

class NaoCobrados implements Definicao
{
    public function titulo(): string
    {
        return 'Atendidos e não cobrados';
    }

    public function descricao(): string
    {
        return 'Atendimento realizado sem venda nem pacote.';
    }

    public function assunto(): string
    {
        return 'Dinheiro';
    }

    public function icone(): Heroicon
    {
        return Heroicon::OutlinedExclamationTriangle;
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
        return PermissoesFinanceiro::vende($u);
    }

    public function dados(Filtro $f, User $u): Dados
    {
        $colunas = [
            new Coluna('paciente', 'Paciente', TipoColuna::Paciente),
            new Coluna('data', 'Data', TipoColuna::DataHora),
            new Coluna('procedimento', 'Procedimento'),
            new Coluna('profissional', 'Profissional'),
            new Coluna('tabela', 'Preço de tabela', TipoColuna::Dinheiro, soma: true),
        ];

        $linhas = ProcedimentosExecutados::de($f, $u)->where('cobranca', ProcedimentosExecutados::NAO_COBRADO);
        $precos = Procedimento::query()->whereIn('id', $linhas->pluck('procedimento_id')->filter())->pluck('preco', 'id');
        $linhas = $linhas->map(function (array $l) use ($precos) {
            $preco = $precos[$l['procedimento_id']] ?? null;

            return $l + ['tabela' => $preco === null ? null : Dinheiro::doBanco($preco)];
        });
        $linhas = Dados::buscar($linhas, $colunas, $f->busca);

        return new Dados($colunas, $linhas, [
            ['Atendimentos sem cobrança', (string) $linhas->count()],
            Dados::emReais('Pela tabela', $linhas->sum('tabela')),
        ], 'O preço de tabela é o do cadastro hoje. Procedimento sem preço não entra na soma.');
    }
}
