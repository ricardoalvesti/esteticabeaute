<?php

namespace App\Domain\Relatorios\Lista;

use App\Domain\Financeiro\Models\Recebimento;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Financeiro\Resultado;
use App\Domain\Relatorios\Coluna;
use App\Domain\Relatorios\Dados;
use App\Domain\Relatorios\Definicao;
use App\Domain\Relatorios\Filtro;
use App\Domain\Relatorios\TipoColuna;
use App\Models\User;
use App\Support\Dinheiro;
use Filament\Support\Icons\Heroicon;

class Recebimentos implements Definicao
{
    public function titulo(): string
    {
        return 'Recebimentos';
    }

    public function descricao(): string
    {
        return 'O que entrou, por forma de pagamento, com a taxa.';
    }

    public function assunto(): string
    {
        return 'Dinheiro';
    }

    public function icone(): Heroicon
    {
        return Heroicon::OutlinedCreditCard;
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
            new Coluna('paciente', 'Paciente', TipoColuna::Paciente),
            new Coluna('data', 'Data', TipoColuna::Data),
            new Coluna('forma', 'Forma'),
            new Coluna('valor', 'Valor', TipoColuna::Dinheiro, soma: true),
            new Coluna('taxa', 'Taxa', TipoColuna::Dinheiro, soma: true),
            new Coluna('liquido', 'Líquido', TipoColuna::Dinheiro, soma: true),
        ];

        // A mesma consulta da tela Resultado: os totais batem.
        $linhas = Resultado::entradas($f->de, $f->ate)->with(['forma', 'parcela.venda.paciente'])
            ->orderByDesc('recebido_em')->orderByDesc('id')->get()
            ->map(function (Recebimento $r) {
                [$valor, $taxa] = [Dinheiro::doBanco($r->valor), Dinheiro::doBanco($r->taxa)];

                return [
                    'paciente' => $r->parcela->venda->paciente->nome,
                    'data' => $r->recebido_em,
                    'forma' => $r->forma->nome,
                    'valor' => $valor,
                    'taxa' => $taxa,
                    'liquido' => $valor - $taxa,
                ];
            })->toBase();
        $linhas = Dados::buscar($linhas, $colunas, $f->busca);

        return new Dados($colunas, $linhas, [
            Dados::emReais('Recebido', $linhas->sum('valor')),
            Dados::emReais('Taxas', $linhas->sum('taxa')),
            Dados::emReais('Líquido', $linhas->sum('liquido')),
        ], 'Conta o dia em que o paciente pagou. Recebimentos estornados não entram.');
    }
}
