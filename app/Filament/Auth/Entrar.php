<?php

namespace App\Filament\Auth;

use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/** Tela de entrada dos dois painéis. O "Esqueci minha senha" só aparece no painel que tem a recuperação ligada. */
class Entrar extends Login
{
    use ComVerificacao;

    /** Quem já está logado é redirecionado ao abrir a tela, sem passar pelo "authenticate". */
    #[Unexposed]
    public function mount(): void
    {
        $this->esquecerDestinoDoOutroPainel();

        parent::mount();
    }

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        $resposta = parent::authenticate();

        if ($resposta !== null) {
            $this->esquecerDestinoDoOutroPainel();
        }

        return $resposta;
    }

    /**
     * Os dois painéis dividem a sessão. Quem passou por /plataforma sem estar logado deixa esse destino guardado,
     * e o login da clínica mandaria para lá, caindo na entrada da plataforma (e o contrário também).
     */
    private function esquecerDestinoDoOutroPainel(): void
    {
        $caminho = trim((string) parse_url((string) session('url.intended'), PHP_URL_PATH), '/');
        $daPlataforma = $caminho === 'plataforma' || str_starts_with($caminho, 'plataforma/');

        if ($daPlataforma !== (filament()->getCurrentPanel()?->getId() === 'plataforma')) {
            session()->forget('url.intended');
        }
    }

    public function form(Schema $schema): Schema
    {
        $formulario = parent::form($schema);

        return $formulario->components([...$formulario->getComponents(withHidden: true), $this->campoVerificacao()]);
    }

    /** O Filament chama isto depois do limite de tentativas e da validação dos campos, antes de olhar a senha. */
    protected function getCredentialsFromFormData(array $data): array
    {
        $this->exigirVerificacao();

        return parent::getCredentialsFromFormData($data);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Entrar';
    }

    public function getHeading(): string|Htmlable|null
    {
        if (filled($this->userUndertakingMultiFactorAuthentication)) {
            return parent::getHeading();
        }

        return filament()->getCurrentPanel()?->getId() === 'plataforma' ? 'Gestão da plataforma' : 'Que bom ter você aqui';
    }

    protected function getPasswordFormComponent(): Component
    {
        /** @var TextInput $campo */
        $campo = parent::getPasswordFormComponent();

        // O link fica ao lado do "Manter conectado", depois do campo, na ordem natural do teclado.
        return $campo->hint(null);
    }

    protected function getRememberFormComponent(): Component
    {
        /** @var Checkbox $campo */
        $campo = parent::getRememberFormComponent();

        return $campo
            ->label('Manter conectado')
            ->extraFieldWrapperAttributes(['class' => 'es-manter'])
            ->hint(filament()->hasPasswordReset()
                ? new HtmlString('<a class="es-esqueci" href="'.e(filament()->getRequestPasswordResetUrl()).'">Esqueci minha senha</a>')
                : null);
    }

    protected function getAuthenticateFormAction(): \Filament\Actions\Action
    {
        return parent::getAuthenticateFormAction()->label('Entrar');
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages(['data.email' => 'E-mail ou senha não conferem. Confira e tente de novo.']);
    }
}
