<?php

namespace App\Domain\Relatorios;

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Financeiro\Models\Parcela;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\Models\VendaItem;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Financeiro\TipoItem;
use App\Domain\Financeiro\ValorExecutado;
use App\Models\User;
use App\Support\Dinheiro;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * O que foi feito nos atendimentos realizados, uma linha por procedimento, com o valor cobrado por ele.
 * Base comum dos relatórios de atendimentos, procedimentos e produção: por isso os totais batem entre si.
 */
class ProcedimentosExecutados
{
    public const NAO_COBRADO = 'Não cobrado';

    /** Quem vê quanto custou. O profissional vê o que fez, sem valores. */
    public static function mostraValor(User $u): bool
    {
        return PermissoesFinanceiro::vende($u);
    }

    /**
     * Do mais recente para o mais antigo. `valor` e `cobranca` vêm sempre: quem monta a tela tira se a pessoa não pode ver.
     *
     * @return Collection<int, array{atendimento_id: int, paciente_id: int, paciente: string, data: Carbon, procedimento_id: ?int, procedimento: string, profissional_id: ?int, profissional: string, cobranca: string, quantidade: int, valor: int}>
     */
    public static function de(Filtro $f, User $u): Collection
    {
        // O profissional só vê o que ele mesmo fez, qualquer que seja o filtro.
        $profissional = $u->papel === PapelUsuario::Profissional ? $u->id : $f->profissionalId;

        return Atendimento::query()
            ->with(['paciente', 'procedimento', 'profissional', 'vendaAtiva.itens.profissional', 'vendaAtiva.parcelas', 'sessao.pacote.venda.itens', 'sessao.pacote.venda.pacotes'])
            ->where('status', StatusAtendimento::Realizado->value)
            ->whereBetween('data_hora', [$f->de->copy()->startOfDay(), $f->ate->copy()->endOfDay()])
            ->orderByDesc('data_hora')->orderByDesc('id')
            ->get()
            ->flatMap(self::linhas(...))
            ->when($profissional, fn (Collection $linhas) => $linhas->where('profissional_id', $profissional))
            ->values();
    }

    /** @return list<array<string, mixed>> */
    private static function linhas(Atendimento $a): array
    {
        $venda = $a->vendaAtiva;
        $itens = $venda ? $venda->itens->filter(fn (VendaItem $i) => $i->tipo === TipoItem::Procedimento) : collect();
        $linhas = $itens->map(fn (VendaItem $i) => [
            'procedimento_id' => $i->procedimento_id,
            'procedimento' => $i->descricao,
            'profissional_id' => $i->profissional_id ?? $a->profissional_id,
            'profissional' => $i->profissional?->name ?? $a->profissional?->name ?? 'Sem profissional',
            'cobranca' => self::cobranca($venda),
            'quantidade' => $i->quantidade,
            'valor' => ValorExecutado::item($i, $venda),
        ])->values()->all();

        // O procedimento do próprio atendimento, quando não foi cobrado como item da venda.
        $jaCobrado = $itens->isNotEmpty() && ($a->procedimento_id === null || $itens->contains('procedimento_id', $a->procedimento_id));

        if (! $jaCobrado) {
            array_unshift($linhas, [
                'procedimento_id' => $a->procedimento_id,
                'procedimento' => $a->procedimento?->nome ?? 'Sem procedimento',
                'profissional_id' => $a->profissional_id,
                'profissional' => $a->profissional?->name ?? 'Sem profissional',
                'cobranca' => match (true) {
                    $a->sessao !== null => 'Pacote',
                    $venda !== null => 'Fora da venda',
                    default => self::NAO_COBRADO,
                },
                'quantidade' => 1,
                'valor' => $a->sessao ? ValorExecutado::sessao($a->sessao->pacote) : 0,
            ]);
        }

        return array_map(fn (array $l) => ['atendimento_id' => $a->id, 'paciente_id' => $a->paciente_id, 'paciente' => $a->paciente->nome, 'data' => $a->data_hora] + $l, $linhas);
    }

    private static function cobranca(Venda $venda): string
    {
        return match (true) {
            Dinheiro::doBanco($venda->total) === 0 => 'Cortesia',
            $venda->saldo() > 0 => 'Em aberto',
            $venda->parcelas->contains(fn (Parcela $p) => $p->dispensada_em !== null) => 'Dispensado',
            default => 'Pago',
        };
    }
}
