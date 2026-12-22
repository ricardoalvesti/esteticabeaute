<?php

namespace App\Domain\Inicio;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Estoque\Models\EstoqueLote;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Produtos\Models\Produto;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Os dados da tela Início, já do jeito que a tela mostra: dia de hoje, amanhã, retornos, pendências e números do mês. */
class PainelInicio
{
    /** Atendimentos de hoje (sem os cancelados): primeiro os que faltam, depois os já resolvidos. */
    public function hoje(): Collection
    {
        $todos = Atendimento::query()
            ->with(['paciente', 'procedimento', 'vendaAtiva', 'sessao'])
            ->whereBetween('data_hora', [Fuso::hoje(), Fuso::hoje()->endOfDay()])
            ->where('status', '!=', StatusAtendimento::Cancelado->value)
            ->orderBy('data_hora')
            ->get();

        [$pendentes, $feitos] = $todos->partition(fn (Atendimento $a) => $a->status === StatusAtendimento::Agendado);

        return collect(['pendentes' => $pendentes->values(), 'feitos' => $feitos->sortByDesc('data_hora')->values()]);
    }

    public function amanha(): Collection
    {
        $dia = Fuso::hoje()->addDay();

        return Atendimento::query()
            ->with(['paciente', 'procedimento'])
            ->where('status', StatusAtendimento::Agendado->value)
            ->whereBetween('data_hora', [$dia, $dia->copy()->endOfDay()])
            ->orderBy('data_hora')
            ->get();
    }

    /** "em 15 min", "agora", "atrasado 10 min" ou "às 14:00" para o próximo atendimento. */
    public static function quando(Atendimento $a): string
    {
        $min = (int) round(Fuso::agora()->diffInMinutes($a->data_hora, false));

        return match (true) {
            $min < -5 => 'atrasado '.self::duracao(-$min),
            $min <= 5 => 'agora',
            $min <= 120 => 'em '.self::duracao($min),
            default => 'às '.$a->data_hora->format('H:i'),
        };
    }

    private static function duracao(int $min): string
    {
        return $min < 60 ? $min.' min' : intdiv($min, 60).'h'.($min % 60 ? str_pad((string) ($min % 60), 2, '0', STR_PAD_LEFT) : '');
    }

    /** Retornos vencidos ou nos próximos 30 dias, em três grupos: atrasados, esta semana e próximas semanas. */
    public function retornos(): Collection
    {
        $hoje = Fuso::hoje();

        $lista = Atendimento::query()
            ->with(['paciente', 'procedimento'])
            ->where('status', StatusAtendimento::Realizado->value)
            ->whereNotNull('retorno_previsto_em')
            ->where('retorno_previsto_em', '<=', $hoje->copy()->addDays(30))
            ->orderBy('retorno_previsto_em')
            ->limit(60)
            ->get();

        return collect([
            'atrasados' => $lista->filter(fn (Atendimento $a) => $a->retorno_previsto_em->lt($hoje))->values(),
            'semana' => $lista->filter(fn (Atendimento $a) => $a->retorno_previsto_em->gte($hoje) && $a->retorno_previsto_em->lte($hoje->copy()->addDays(7)))->values(),
            'depois' => $lista->filter(fn (Atendimento $a) => $a->retorno_previsto_em->gt($hoje->copy()->addDays(7)))->values(),
        ]);
    }

    public static function textoRetorno(Atendimento $a): string
    {
        $hoje = Fuso::hoje();
        $dias = (int) $hoje->diffInDays($a->retorno_previsto_em, false);

        return match (true) {
            $dias < 0 => 'venceu há '.(-$dias).(-$dias === 1 ? ' dia' : ' dias'),
            $dias === 0 => 'vence hoje',
            $dias === 1 => 'vence amanhã',
            $dias <= 7 => 'vence '.$a->retorno_previsto_em->translatedFormat('l, d/m'),
            default => 'vence em '.$a->retorno_previsto_em->format('d/m'),
        };
    }

    /** O que espera alguém da equipe. Lista vazia: nada a fazer. */
    public function pendencias(): array
    {
        $rascunhos = Ficha::query()->where('status', StatusFicha::Rascunho->value)->count();
        $assinadas = Ficha::query()->where('status', StatusFicha::Assinada->value)->count();

        return array_values(array_filter([
            $rascunhos ? ($rascunhos === 1 ? '1 ficha ainda sem assinatura do paciente' : $rascunhos.' fichas ainda sem assinatura do paciente') : null,
            $assinadas ? ($assinadas === 1 ? '1 ficha assinada esperando ser finalizada' : $assinadas.' fichas assinadas esperando ser finalizadas') : null,
        ]));
    }

    /** @return list<string> contas a pagar vencidas e dos próximos 7 dias */
    public function contas(): array
    {
        $vencidas = Despesa::query()->atrasadas()->count();
        $perto = Despesa::query()->emAberto()->whereBetween('vencimento', [Fuso::hoje()->toDateString(), Fuso::hoje()->addDays(7)->toDateString()])->count();

        return array_values(array_filter([
            $vencidas ? ($vencidas === 1 ? '1 conta vencida' : $vencidas.' contas vencidas') : null,
            $perto ? ($perto === 1 ? '1 conta vence' : $perto.' contas vencem').' em até 7 dias' : null,
        ]));
    }

    /** @return list<string> lotes vencidos, a vencer e produtos no mínimo. Vazia: nada a fazer ou estoque desligado. */
    public function estoque(): array
    {
        if (! EstoqueFluxo::ligado()) {
            return [];
        }

        $hoje = Fuso::hoje()->toDateString();
        $lotes = EstoqueLote::aVencer()->whereHas('produto', fn ($query) => $query->whereNotNull('controla_estoque_desde'))->pluck('validade');
        $vencidos = $lotes->filter(fn (Carbon $v) => $v->toDateString() < $hoje)->count();
        $vencendo = $lotes->count() - $vencidos;
        $baixos = Produto::comEstoqueBaixo()->count();

        return array_values(array_filter([
            $vencidos ? ($vencidos === 1 ? '1 lote vencido no estoque' : $vencidos.' lotes vencidos no estoque') : null,
            $vencendo ? ($vencendo === 1 ? '1 lote vence' : $vencendo.' lotes vencem').' em até '.EstoqueLote::DIAS_DE_AVISO.' dias' : null,
            $baixos ? ($baixos === 1 ? '1 produto com estoque baixo' : $baixos.' produtos com estoque baixo') : null,
        ]));
    }

    /** @return array{atendimentos: int, novos: int, faltas: int} */
    public function numerosDoMes(): array
    {
        $inicio = Fuso::hoje()->startOfMonth();
        $fim = $inicio->copy()->endOfMonth();
        $doMes = Atendimento::query()->whereBetween('data_hora', [$inicio, $fim]);

        // created_at é gravado em UTC: converte o mês local para o instante real.
        $deUtc = fn (Carbon $c) => Carbon::parse($c->format('Y-m-d H:i:s'), Fuso::nome())->utc();

        return [
            'atendimentos' => (clone $doMes)->where('status', StatusAtendimento::Realizado->value)->count(),
            'novos' => Paciente::query()->whereBetween('created_at', [$deUtc($inicio), $deUtc($fim)])->count(),
            'faltas' => (clone $doMes)->where('status', StatusAtendimento::Faltou->value)->count(),
        ];
    }
}
