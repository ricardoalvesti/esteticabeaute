<?php

namespace App\Filament\Auth;

use Filament\Actions\Action;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\URL;

/** "Esqueci minha senha": envia por e-mail um link que vale 60 minutos. */
class PedirNovaSenha extends RequestPasswordReset
{
    use ComVerificacao;

    public function form(Schema $schema): Schema
    {
        return $schema->components([$this->getEmailFormComponent(), $this->campoVerificacao()]);
    }

    /** Chamado depois do limite de pedidos e da validação do e-mail, antes de enviar o link. */
    protected function getCredentialsFromFormData(array $data): array
    {
        $this->exigirVerificacao();

        return parent::getCredentialsFromFormData($data);
    }

    public function request(): void
    {
        // O link do e-mail usa sempre o endereço oficial (APP_URL), nunca o cabeçalho Host de quem pediu.
        URL::forceRootUrl(config('app.url'));

        try {
            parent::request();
        } finally {
            URL::forceRootUrl(null); // o Octane reaproveita o processo
        }
    }

    public function getHeading(): string|Htmlable|null
    {
        return 'Esqueceu a senha?';
    }

    protected function getRequestFormAction(): Action
    {
        return parent::getRequestFormAction()->label('Enviar link');
    }

    public function loginAction(): Action
    {
        return parent::loginAction()->label('Voltar para a entrada');
    }

    /** Mesma resposta com ou sem conta, para não revelar quem tem cadastro. */
    protected function getFailureNotification(string $status): ?Notification
    {
        return $this->getSentNotification($status);
    }

    protected function getSentNotification(string $status): ?Notification
    {
        return Notification::make()
            ->title('Confira seu e-mail')
            ->body('Se este e-mail tiver cadastro, o link para criar uma nova senha chega em alguns minutos. Veja também o spam.')
            ->success()
            ->persistent();
    }
}
