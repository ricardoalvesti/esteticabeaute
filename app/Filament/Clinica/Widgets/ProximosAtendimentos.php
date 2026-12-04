<?php

namespace App\Filament\Clinica\Widgets;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
use App\Support\Fuso;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class ProximosAtendimentos extends TableWidget
{
    protected static ?string $heading = 'Próximos atendimentos';

    protected int|string|array $columnSpan = 1;

    protected static ?int $sort = 3;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Atendimento::query()
                    ->with(['paciente', 'procedimento'])
                    ->where('status', StatusAtendimento::Agendado->value)
                    ->where('data_hora', '>=', Fuso::hoje())
                    ->orderBy('data_hora')
                    ->limit(8)
            )
            ->columns([
                TextColumn::make('data_hora')->label('Quando')->dateTime('d/m H:i')->weight('semibold'),
                TextColumn::make('paciente.nome')->label('Paciente')->description(fn (Atendimento $r) => $r->procedimento?->nome),
            ])
            ->recordActions([
                Action::make('realizado')->label('Realizado')->icon(Heroicon::OutlinedCheckCircle)->color('success')->iconButton()
                    ->action(function (Atendimento $record): void {
                        $record->update(['status' => StatusAtendimento::Realizado]);
                        Notification::make()->title('Atendimento realizado')->success()->send();
                    }),
            ])
            ->recordUrl(fn (Atendimento $r) => AtendimentoResource::getUrl('edit', ['record' => $r]))
            ->paginated(false)
            ->emptyStateHeading('Agenda livre')
            ->emptyStateDescription('Nenhum atendimento agendado daqui para frente.')
            ->emptyStateIcon(Heroicon::OutlinedCalendarDays);
    }
}
