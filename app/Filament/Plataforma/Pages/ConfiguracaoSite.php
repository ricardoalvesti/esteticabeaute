<?php

namespace App\Filament\Plataforma\Pages;

use App\Domain\Plataforma\ContatoDoSite;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** O que o backoffice ajusta na página inicial pública: o WhatsApp do botão "Fale conosco". */
class ConfiguracaoSite extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|UnitEnum|null $navigationGroup = 'Comercial';

    protected static ?string $title = 'Página inicial';

    protected static ?string $slug = 'pagina-inicial';

    protected string $view = 'filament.pages.configuracao-site';

    public ?array $data = [];

    public function mount(): void
    {
        $contato = ContatoDoSite::atual();

        $this->form->fill(['whatsapp' => $contato->numeroFormatado(), 'mensagem' => $contato->mensagem]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Botão "Fale conosco"')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->description('Quem toca no botão da página inicial abre uma conversa neste WhatsApp, com a mensagem já escrita.')
                    ->schema([
                        TextInput::make('whatsapp')->label('WhatsApp que recebe as conversas')->tel()->telRegex('/^[\d\s()+.\-]*$/')
                            ->placeholder('(85) 99999-9999')->maxLength(25)
                            ->helperText('Com DDD. Em branco, o botão não aparece na página.')
                            ->rule(static fn (): Closure => static function (string $campo, mixed $valor, Closure $falha): void {
                                if (filled($valor) && ContatoDoSite::limpar((string) $valor) === null) {
                                    $falha('Confira o número: ele precisa ter o DDD e 8 ou 9 dígitos.');
                                }
                            }),
                        Textarea::make('mensagem')->label('Mensagem que já vem escrita')->rows(3)->maxLength(500)
                            ->placeholder(ContatoDoSite::MENSAGEM_PADRAO)
                            ->helperText('A pessoa pode mudar o texto antes de enviar. Em branco, volta ao texto padrão.'),
                    ]),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('verPagina')->label('Ver a página')->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                ->url(fn () => route('site.inicio'), shouldOpenInNewTab: true),
            Action::make('testar')->label('Testar o WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('gray')
                ->visible(fn () => ContatoDoSite::atual()->link() !== null)
                ->url(fn () => ContatoDoSite::atual()->link(), shouldOpenInNewTab: true),
        ];
    }

    public function salvar(): void
    {
        $dados = $this->form->getState();

        ContatoDoSite::gravar($dados['whatsapp'] ?? null, $dados['mensagem'] ?? null);
        $this->mount();

        Notification::make()->title('Configuração salva')->success()->send();
    }
}
