<?php

namespace App\Filament\Clinica\Pages;

use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Dia em que a semana começa e horário de funcionamento da clínica (mostrados na Agenda). Só o administrador acessa. */
class ConfiguracaoAgenda extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Administração';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Configurar agenda';

    protected static ?string $title = 'Configurar agenda';

    protected static ?string $slug = 'configurar-agenda';

    protected string $view = 'filament.pages.configuracao-agenda';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->ehAdmin();
    }

    public function mount(): void
    {
        $this->form->fill(auth()->user()->conta->only(['agenda_inicio_semana', 'agenda_hora_inicio', 'agenda_hora_fim']));
    }

    public function form(Schema $schema): Schema
    {
        $horas = collect(range(0, 24))->mapWithKeys(fn ($h) => [$h => sprintf('%02d:00', $h)])->all();

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Agenda')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->description('Como o calendário aparece para a equipe.')
                    ->columns(['default' => 1, 'md' => 3])
                    ->schema([
                        Select::make('agenda_inicio_semana')->label('A semana começa na')
                            ->options([0 => 'Domingo', 1 => 'Segunda-feira'])->required()->native(false),
                        Select::make('agenda_hora_inicio')->label('A clínica abre às')
                            ->options(array_slice($horas, 0, 24, true))->required()->native(false),
                        Select::make('agenda_hora_fim')->label('A clínica fecha às')
                            ->options(array_slice($horas, 1, null, true))->required()->native(false)
                            ->helperText('Atendimentos fora desse horário continuam aparecendo.'),
                    ]),
            ]);
    }

    public function salvar(): void
    {
        $dados = $this->form->getState();
        $inicio = (int) $dados['agenda_hora_inicio'];
        $fim = (int) $dados['agenda_hora_fim'];

        if ($fim <= $inicio) {
            Notification::make()->title('O horário de fechar precisa ser depois do de abrir')->danger()->send();

            return;
        }

        auth()->user()->conta->update([
            'agenda_inicio_semana' => (int) $dados['agenda_inicio_semana'] === 1 ? 1 : 0,
            'agenda_hora_inicio' => $inicio,
            'agenda_hora_fim' => $fim,
        ]);

        Notification::make()->title('Configuração salva')->success()->send();
    }
}
