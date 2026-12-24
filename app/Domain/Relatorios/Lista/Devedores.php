<?php

namespace App\Domain\Relatorios\Lista;

use App\Domain\Financeiro\Models\Parcela;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Definicao;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\TipoColuna;
use App\Models\User;
use App\Support\Fuso;
use Filament\Support\Icons\Heroicon;

class Devedores implements Definicao
{
    public function titulo(): string
    {
        return 'Quem está devendo';
    }

    public function descricao(): string
    {
        return 'Parcelas em aberto, com os dias de atraso.';
    }

    public function assunto(): string
    {
        return 'Dinheiro';
    }

    public function icone(): Heroicon
    {
        return Heroicon::OutlinedBanknotes;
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
            new Coluna('venda', 'Venda'),
            new Coluna('vencimento', 'Vencimento', TipoColuna::Data),
            new Coluna('situacao', 'Situação', TipoColuna::Selo),
            new Coluna('atraso', 'Dias de atraso', TipoColuna::Numero),
            new Coluna('falta', 'Falta pagar', TipoColuna::Dinheiro, soma: true),
            new Coluna('whatsapp', '', TipoColuna::WhatsApp),
        ];

        $hoje = Fuso::hoje();
        $linhas = Parcela::query()->emAberto()->with(['venda.paciente', 'venda' => fn ($query) => $query->withCount('parcelas')])
            ->orderBy('vencimento')->orderBy('id')->get()
            ->map(function (Parcela $p) use ($hoje) {
                $vencida = $p->vencimento->lt($hoje);

                return [
                    'paciente' => $p->venda->paciente->nome,
                    'venda' => "nº {$p->venda->numero}, parcela {$p->numero} de {$p->venda->parcelas_count}",
                    'vencimento' => $p->vencimento,
                    'situacao' => $vencida ? 'Vencida' : 'A vencer',
                    'atraso' => $vencida ? (int) $p->vencimento->diffInDays($hoje) : null,
                    'falta' => $p->saldo(),
                    'whatsapp' => $p->venda->paciente->linkWhatsapp(),
                ];
            })->toBase();
        $linhas = Dados::buscar($linhas, $colunas, $f->busca);

        return new Dados($colunas, $linhas, [
            Dados::emReais('Total em aberto', $linhas->sum('falta')),
            Dados::emReais('Já vencido', $linhas->where('situacao', 'Vencida')->sum('falta')),
        ]);
    }
}
