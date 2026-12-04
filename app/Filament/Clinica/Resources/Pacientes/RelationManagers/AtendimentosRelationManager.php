<?php

namespace App\Filament\Clinica\Resources\Pacientes\RelationManagers;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
use App\Support\Fuso;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Aba "Procedimentos" da ficha: linha do tempo dos atendimentos do paciente. */
class AtendimentosRelationManager extends RelationManager
{
    protected static string $relationship = 'atendimentos';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedClock;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Procedimentos';
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->atendimentos()->count();
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['procedimento', 'profissional']))
            ->defaultSort('data_hora', 'desc')
            ->columns([
                TextColumn::make('data_hora')->label('Quando')->dateTime('d/m/Y H:i')->sortable()->weight('semibold'),
                TextColumn::make('procedimento.nome')->label('Procedimento')->placeholder('—')
                    ->description(fn (Atendimento $r) => $r->etapa),
                TextColumn::make('profissional.name')->label('Profissional')->placeholder('—')->toggleable(),
                TextColumn::make('status')->label('Situação')->badge(),
                TextColumn::make('retorno_previsto_em')->label('Retorno previsto')->date('d/m/Y')->placeholder('—')->toggleable(),
            ])
            ->headerActions([
                Action::make('registrar')
                    ->label('Registrar atendimento')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->color('accent')
                    ->modalHeading('Novo atendimento')
                    ->modalSubmitActionLabel('Salvar atendimento')
                    ->schema([
                        Select::make('procedimento_id')->label('Procedimento')
                            ->options(fn () => Procedimento::query()->where('ativo', true)->orderBy('nome')->pluck('nome', 'id'))->searchable(),
                        DateTimePicker::make('data_hora')->label('Data e hora')->seconds(false)->native(false)
                            ->displayFormat('d/m/Y H:i')->default(fn () => Fuso::agora()->addHour()->startOfHour())->required(),
                        Textarea::make('observacoes')->label('Observações')->rows(2),
                    ])
                    ->action(function (array $data): void {
                        Atendimento::create($data + ['paciente_id' => $this->getOwnerRecord()->id, 'profissional_id' => auth()->id()]);
                        Notification::make()->title('Atendimento salvo')->success()->send();
                    }),
            ])
            ->recordUrl(fn (Atendimento $r) => AtendimentoResource::getUrl('edit', ['record' => $r]))
            ->emptyStateHeading('Nenhum atendimento ainda')
            ->emptyStateDescription('Use "Registrar atendimento" para criar o primeiro.');
    }
}
