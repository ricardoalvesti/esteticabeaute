<?php

namespace App\Filament\Clinica\Resources\Pacientes\RelationManagers;

use App\Domain\Protocolos\Models\Acompanhamento;
use App\Domain\Protocolos\Models\Protocolo;
use App\Filament\Clinica\Resources\Protocolos\AcompanhamentoResource;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Aba "Protocolos": tratamentos em série do paciente, com o andamento das sessões. */
class ProtocolosRelationManager extends RelationManager
{
    protected static string $relationship = 'acompanhamentos';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedQueueList;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Protocolos';
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->acompanhamentos()->count();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('protocolo'))
            ->defaultSort('iniciado_em', 'desc')
            ->columns([
                TextColumn::make('protocolo.nome')->label('Protocolo')->weight('semibold'),
                TextColumn::make('iniciado_em')->label('Início')->date('d/m/Y'),
                TextColumn::make('progresso')->label('Sessões')->badge()->color('gray')
                    ->state(function (Acompanhamento $r) {
                        $p = $r->progresso();

                        return "{$p['feitas']} de {$p['total']}";
                    }),
                TextColumn::make('status')->label('Situação')->badge(),
            ])
            ->headerActions([
                Action::make('iniciar')->label('Iniciar protocolo')->icon(Heroicon::OutlinedPlusCircle)->color('accent')
                    ->modalHeading('Iniciar protocolo')
                    ->modalSubmitActionLabel('Iniciar e criar agenda')
                    ->schema(AcompanhamentoResource::camposInicio(false))
                    ->action(function (array $data): void {
                        Acompanhamento::iniciar(
                            $this->getOwnerRecord(),
                            Protocolo::findOrFail($data['protocolo_id']),
                            Carbon::parse($data['iniciado_em']),
                            auth()->id(),
                            $data['observacoes'] ?? null,
                        );

                        Notification::make()->title('Protocolo iniciado')->body('A agenda das etapas foi criada.')->success()->send();
                    }),
            ])
            ->recordActions([
                ViewAction::make()->label('Ver sessões')->icon(Heroicon::OutlinedCalendarDays)
                    ->url(fn (Acompanhamento $r) => AcompanhamentoResource::getUrl('view', ['record' => $r])),
            ])
            ->recordUrl(fn (Acompanhamento $r) => AcompanhamentoResource::getUrl('view', ['record' => $r]))
            ->emptyStateHeading('Nenhum protocolo ainda')
            ->emptyStateDescription('Inicie um protocolo e a agenda das sessões é criada de uma vez.');
    }
}
