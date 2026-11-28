<?php

namespace App\Console\Commands;

use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Lembretes\EnviadorDeEmails;
use App\Domain\Lembretes\GeradorDeLembretes;
use Illuminate\Console\Command;

class ProcessarLembretes extends Command
{
    protected $signature = 'lembretes:processar';

    protected $description = 'Gera a fila de lembretes de cada clínica ativa e envia os de e-mail';

    public function handle(GeradorDeLembretes $gerador, EnviadorDeEmails $enviador, ContaAtual $atual): int
    {
        $total = ['novos' => 0, 'emails' => 0];

        Conta::ativas()->where('lembretes_ativos', true)->each(function (Conta $conta) use ($gerador, $enviador, $atual, &$total) {
            $atual->comoConta($conta, function () use ($conta, $gerador, $enviador, &$total) {
                $total['novos'] += $gerador->gerar($conta);
                $total['emails'] += $enviador->enviar($conta);
            });
        });

        $this->info("Lembretes novos: {$total['novos']} · e-mails enviados: {$total['emails']}");

        return self::SUCCESS;
    }
}
