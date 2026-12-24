<?php

namespace App\Domain\Relatorios\Lista;

use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Definicao;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\ProcedimentosExecutados;
use App\Domain\Relatorios\TipoColuna;
use App\Models\User;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Arr;

class Atendimentos implements Definicao
{
    public function titulo(): string
    {
        return 'Atendimentos realizados';
    }

    public function descricao(): string
    {
        return 'Quem foi atendido, o que foi feito e por quem.';
    }

    public function assunto(): string
    {
        return 'Atendimentos';
    }

    public function icone(): Heroicon
    {
        return Heroicon::OutlinedListBullet;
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
        return true;
    }

    public function dados(Filtro $f, User $u): Dados
    {
        $comValor = ProcedimentosExecutados::mostraValor($u);
        $colunas = [
            new Coluna('paciente', 'Paciente', TipoColuna::Paciente),
            new Coluna('data', 'Data', TipoColuna::DataHora),
            new Coluna('procedimento', 'Procedimento'),
            new Coluna('profissional', 'Profissional'),
            ...($comValor ? [new Coluna('cobranca', 'Cobrança', TipoColuna::Selo), new Coluna('valor', 'Valor', TipoColuna::Dinheiro, soma: true)] : []),
        ];

        $linhas = ProcedimentosExecutados::de($f, $u)
            ->map(fn (array $l) => ['procedimento' => $l['procedimento'].($l['quantidade'] > 1 ? " ({$l['quantidade']}x)" : '')] + $l)
            ->when(! $comValor, fn ($linhas) => $linhas->map(fn (array $l) => Arr::except($l, ['valor', 'cobranca'])));
        $linhas = Dados::buscar($linhas, $colunas, $f->busca);

        return new Dados($colunas, $linhas, [
            ['Atendimentos', (string) $linhas->unique('atendimento_id')->count()],
            ['Pacientes diferentes', (string) $linhas->unique('paciente_id')->count()],
            ...($comValor ? [Dados::emReais('Valor dos procedimentos', $linhas->sum('valor'))] : []),
        ], $comValor
            ? 'O valor é o que foi cobrado pelo procedimento, já com desconto. Sessão de pacote mostra a parte dela no preço do pacote. Produtos, exames e vendas sem atendimento não entram. Valor cobrado não é o mesmo que dinheiro recebido.'
            : null);
    }
}
