<?php

namespace App\Filament\Clinica\Pages;

use App\Filament\Clinica\Concerns\EmConfiguracoes;
use BackedEnum;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Quem preenche as fichas de anamnese. Só o administrador acessa. */
class ConfiguracaoFichas extends Page implements HasSchemas
{
    use EmConfiguracoes, InteractsWithSchemas;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $title = 'Configurar fichas';

    protected static ?string $slug = 'configurar-fichas';

    protected string $view = 'filament.pages.configuracao-agenda';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->ehAdmin();
    }

    public function mount(): void
    {
        $this->form->fill(['fichas_recepcao_preenche' => (bool) auth()->user()->conta->fichas_recepcao_preenche]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Fichas de anamnese')
                ->icon(Heroicon::OutlinedShieldCheck)
                ->description('Fichas têm dados de saúde. Registrar a aplicação e finalizar é sempre do profissional ou administrador.')
                ->schema([
                    Toggle::make('fichas_recepcao_preenche')->label('Recepção pode preencher a anamnese e colher a assinatura'),
                ]),
        ]);
    }

    public function salvar(): void
    {
        auth()->user()->conta->update(['fichas_recepcao_preenche' => (bool) ($this->form->getState()['fichas_recepcao_preenche'] ?? false)]);

        Notification::make()->title('Configuração salva')->success()->send();
    }
}
