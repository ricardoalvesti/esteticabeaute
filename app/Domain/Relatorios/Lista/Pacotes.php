<?php

namespace App\Domain\Relatorios\Lista;

use App\Domain\Financeiro\Models\PacientePacote;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Financeiro\SituacaoPacote;
use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Definicao;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\TipoColuna;
use App\Models\User;
use Filament\Support\Icons\Heroicon;

class Pacotes implements Definicao
{
    public function titulo(): string
    {
        return 'Pacotes com sessões a usar';
    }

    public function descricao(): string
    {
        return 'Sessões já vendidas que ainda serão feitas.';
    }

    public function assunto(): string
    {
        return 'Dinheiro';
    }

    public function icone(): Heroicon
    {
        return Heroicon::OutlinedCube;
    }

    public function usaPeriodo(): bool
    {
        return false;
    }

    public function usaProfissional(): bool
    {
        return false;
    }

    public function pode(User $u): bool
    {
        return PermissoesFinanceiro::vende($u);
    }

    public function dados(Filtro $f, User $u): Dados
    {
        $colunas = [
            new Coluna('paciente', 'Paciente', TipoColuna::Paciente),
            new Coluna('pacote', 'Pacote'),
            new Coluna('procedimento', 'Procedimento'),
            new Coluna('sessoes', 'Sessões', TipoColuna::Numero),
            new Coluna('usadas', 'Usadas', TipoColuna::Numero),
            new Coluna('restam', 'Restam', TipoColuna::Numero, soma: true),
            new Coluna('vence', 'Vence em', TipoColuna::Data),
            new Coluna('situacao', 'Situação', TipoColuna::Selo),
            new Coluna('whatsapp', '', TipoColuna::WhatsApp),
        ];

        $linhas = PacientePacote::query()->comSaldo()->with(['paciente', 'venda'])->withCount('usosAtivos')
            ->orderByRaw('vence_em asc nulls last')->orderBy('id')->get()
            ->map(fn (PacientePacote $p) => [
                'paciente' => $p->paciente->nome,
                'pacote' => $p->nome,
                'procedimento' => $p->procedimento_nome,
                'sessoes' => $p->sessoes,
                'usadas' => $p->usadas(),
                'restam' => $p->restantes(),
                'vence' => $p->vence_em,
                'situacao' => $p->situacao()->getLabel(),
                'whatsapp' => $p->paciente->linkWhatsapp(),
            ])->toBase();
        $linhas = Dados::buscar($linhas, $colunas, $f->busca);

        return new Dados($colunas, $linhas, [
            ['Sessões a fazer', (string) $linhas->sum('restam')],
            ['Em pacotes vencidos', (string) $linhas->where('situacao', SituacaoPacote::Vencido->getLabel())->sum('restam')],
        ], 'Pacote vencido ainda aparece, porque você pode prorrogar. Sem data em “Vence em”, o pacote não tem validade.');
    }
}
