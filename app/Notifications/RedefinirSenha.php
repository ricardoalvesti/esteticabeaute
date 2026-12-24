<?php

namespace App\Notifications;

use Filament\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** E-mail do "Esqueci minha senha", em português e com o visual do Harmonisys. */
class RedefinirSenha extends ResetPassword
{
    protected function buildMailMessage($url): MailMessage
    {
        return (new MailMessage)
            ->subject('Crie uma nova senha no Harmonisys')
            ->view('emails.redefinir-senha', [
                'url' => $url,
                'minutos' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
            ]);
    }
}
