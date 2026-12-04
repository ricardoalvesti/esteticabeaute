<?php

namespace App\Domain\Lembretes;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Contas\Models\Conta;
use App\Domain\Lembretes\Models\Lembrete;
use App\Domain\Pacientes\Models\Paciente;
use App\Support\Fuso;

/**
 * Cria a fila de lembretes da clínica ativa (rode dentro de `ContaAtual::comoConta`).
 * Só para pacientes que autorizaram o uso dos dados (LGPD) e não recusaram lembretes.
 * Idempotente: a chave única (atendimento, tipo, canal) impede repetição.
 */
class GeradorDeLembretes
{
    /** Retornos vencidos há mais que isso deixam de gerar lembrete automático. */
    private const RETORNO_ATRASO_MAXIMO_DIAS = 60;

    /** @return int quantos lembretes novos entraram na fila */
    public function gerar(Conta $conta): int
    {
        if (! $conta->lembretes_ativos) {
            return 0;
        }

        return $this->sessoes($conta) + $this->retornos($conta);
    }

    private function sessoes(Conta $conta): int
    {
        $limite = Fuso::agora()->addHours($conta->lembrete_sessao_horas);

        $atendimentos = Atendimento::query()
            ->with(['paciente', 'procedimento'])
            ->where('status', StatusAtendimento::Agendado->value)
            ->where('data_hora', '>', Fuso::agora())
            ->where('data_hora', '<=', $limite)
            ->get();

        $novos = 0;

        foreach ($atendimentos as $a) {
            $novos += $this->enfileirar($conta, $a, Lembrete::TIPO_SESSAO, MensagemLembrete::sessao($conta, $a));
        }

        return $novos;
    }

    private function retornos(Conta $conta): int
    {
        $atendimentos = Atendimento::query()
            ->with(['paciente', 'procedimento', 'acompanhamento.protocolo'])
            ->where('status', StatusAtendimento::Realizado->value)
            ->whereNotNull('retorno_previsto_em')
            ->where('retorno_previsto_em', '<=', Fuso::hoje()->addDays($conta->lembrete_retorno_dias))
            ->where('retorno_previsto_em', '>=', Fuso::hoje()->subDays(self::RETORNO_ATRASO_MAXIMO_DIAS))
            // Já voltou ou já tem horário marcado depois do atendimento: nada a lembrar.
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')->from('atendimentos as depois')
                    ->whereColumn('depois.paciente_id', 'atendimentos.paciente_id')
                    ->whereColumn('depois.data_hora', '>', 'atendimentos.data_hora')
                    ->whereIn('depois.status', [StatusAtendimento::Agendado->value, StatusAtendimento::Realizado->value]);
            })
            ->get();

        $novos = 0;

        foreach ($atendimentos as $a) {
            $novos += $this->enfileirar($conta, $a, Lembrete::TIPO_RETORNO, MensagemLembrete::retorno($conta, $a));
        }

        return $novos;
    }

    private function enfileirar(Conta $conta, Atendimento $a, string $tipo, string $mensagem): int
    {
        /** @var Paciente|null $p */
        $p = $a->paciente;

        if (! $p || ! $p->ativo || ! $p->aceita_lembretes || $p->aceite_lgpd_em === null) {
            return 0;
        }

        $canais = [];

        if ($conta->lembrete_email && filled($p->email)) {
            $canais[] = Lembrete::CANAL_EMAIL;
        }

        if ($conta->lembrete_whatsapp && $p->telefoneWhatsapp() !== null) {
            $canais[] = Lembrete::CANAL_WHATSAPP;
        }

        $novos = 0;

        foreach ($canais as $canal) {
            $lembrete = Lembrete::firstOrCreate(
                ['atendimento_id' => $a->id, 'tipo' => $tipo, 'canal' => $canal],
                ['paciente_id' => $p->id, 'mensagem' => $mensagem],
            );

            $novos += $lembrete->wasRecentlyCreated ? 1 : 0;
        }

        return $novos;
    }
}
