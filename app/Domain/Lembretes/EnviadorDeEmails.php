<?php

namespace App\Domain\Lembretes;

use App\Domain\Contas\Models\Conta;
use App\Domain\Lembretes\Models\Lembrete;
use App\Mail\LembreteMail;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Envia por e-mail os lembretes pendentes da clínica ativa. WhatsApp fica na fila para envio com um toque. */
class EnviadorDeEmails
{
    /** @return int quantos e-mails saíram */
    public function enviar(Conta $conta): int
    {
        $enviados = 0;

        $pendentes = Lembrete::query()->with('paciente')
            ->where('canal', Lembrete::CANAL_EMAIL)->where('status', Lembrete::PENDENTE)->get();

        foreach ($pendentes as $lembrete) {
            $email = $lembrete->paciente?->email;

            if (blank($email) || ! $lembrete->paciente->aceita_lembretes) {
                $lembrete->update(['status' => Lembrete::IGNORADO]);

                continue;
            }

            try {
                Mail::to($email)->send(new LembreteMail($lembrete, $conta->nome, $conta->email));
                $lembrete->marcarEnviado();
                $enviados++;
            } catch (Throwable $e) {
                $lembrete->update(['status' => Lembrete::FALHOU, 'erro' => str($e->getMessage())->limit(300)->toString()]);
            }
        }

        return $enviados;
    }
}
