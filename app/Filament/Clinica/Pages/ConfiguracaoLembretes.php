<?php

namespace App\Filament\Clinica\Pages;

use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Liga e ajusta os lembretes automáticos da clínica. Só o administrador acessa. */
class ConfiguracaoLembretes extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'Administração';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Configurar lembretes';

    protected static ?string $title = 'Configurar lembretes';

    protected static ?string $slug = 'configurar-lembretes';

    protected string $view = 'filament.pages.configuracao-lembretes';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->ehAdmin();
    }

    public function mount(): void
    {
        $conta = auth()->user()->conta;

        $this->form->fill($conta->only(['lembretes_ativos', 'lembrete_sessao_horas', 'lembrete_retorno_dias', 'lembrete_email', 'lembrete_whatsapp']));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Lembretes automáticos')
                    ->icon(Heroicon::OutlinedBellAlert)
                    ->description('Avisos curtos para o paciente: antes de cada atendimento e quando chegar a hora do retorno.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        Toggle::make('lembretes_ativos')->label('Ligar lembretes automáticos')->columnSpanFull()
                            ->helperText('Desligado, nada é gerado nem enviado.'),
                        TextInput::make('lembrete_sessao_horas')->label('Avisar da sessão com quantas horas de antecedência')
                            ->numeric()->minValue(1)->maxValue(168)->required()->suffix('horas'),
                        TextInput::make('lembrete_retorno_dias')->label('Avisar do retorno com quantos dias de antecedência')
                            ->numeric()->minValue(0)->maxValue(120)->required()->suffix('dias'),
                        Toggle::make('lembrete_email')->label('Enviar por e-mail (automático)')
                            ->helperText('Sai sozinho, para pacientes com e-mail cadastrado.'),
                        Toggle::make('lembrete_whatsapp')->label('Preparar para WhatsApp')
                            ->helperText('Entra na fila "Lembretes": um toque abre a conversa com a mensagem pronta.'),
                    ]),
            ]);
    }

    public function salvar(): void
    {
        $dados = $this->form->getState();

        auth()->user()->conta->update([
            'lembretes_ativos' => (bool) $dados['lembretes_ativos'],
            'lembrete_sessao_horas' => (int) $dados['lembrete_sessao_horas'],
            'lembrete_retorno_dias' => (int) $dados['lembrete_retorno_dias'],
            'lembrete_email' => (bool) $dados['lembrete_email'],
            'lembrete_whatsapp' => (bool) $dados['lembrete_whatsapp'],
        ]);

        Notification::make()->title('Configuração salva')->success()->send();
    }
}
