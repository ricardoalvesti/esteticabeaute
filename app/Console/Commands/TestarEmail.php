<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Envia uma mensagem de teste pelo servidor configurado, para validar o SMTP antes de ligar os lembretes. */
class TestarEmail extends Command
{
    protected $signature = 'es:email:testar {destino : E-mail que vai receber a mensagem de teste}';

    protected $description = 'Envia um e-mail de teste com a configuração atual (MAIL_*)';

    public function handle(): int
    {
        $mailer = (string) config('mail.default');
        $this->line("Servidor de envio (MAIL_MAILER): {$mailer}");

        if (in_array($mailer, ['log', 'array'], true)) {
            $this->warn("MAIL_MAILER={$mailer}: nada sai de verdade (só é gravado no log). Configure SMTP para produção.");
        }

        try {
            Mail::raw(
                "Teste de envio do Harmonisys: Estética & Saúde.\nSe você recebeu esta mensagem, o servidor de e-mail está configurado.",
                fn ($m) => $m->to($this->argument('destino'))->subject('Teste de e-mail — Harmonisys'),
            );
        } catch (Throwable $e) {
            $this->error('Falhou: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Mensagem entregue ao servidor de envio. Confirme a chegada na caixa de entrada (e no spam).');

        return self::SUCCESS;
    }
}
