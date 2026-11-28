<?php

namespace App\Mail;

use App\Domain\Lembretes\Models\Lembrete;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class LembreteMail extends Mailable
{
    public function __construct(public Lembrete $lembrete, public string $clinica, public ?string $emailClinica = null) {}

    public function envelope(): Envelope
    {
        $assunto = $this->lembrete->tipo === Lembrete::TIPO_SESSAO
            ? "Lembrete do seu atendimento · {$this->clinica}"
            : "Hora do seu retorno · {$this->clinica}";

        return new Envelope(
            subject: $assunto,
            replyTo: $this->emailClinica ? [new Address($this->emailClinica, $this->clinica)] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.lembrete', with: ['mensagem' => $this->lembrete->mensagem, 'clinica' => $this->clinica]);
    }
}
