<?php

namespace App\Filament\Clinica\Resources\Financeiro\RelationManagers;

use App\Domain\Financeiro\Models\Recebimento;
use App\Domain\Financeiro\VendaFluxo;
use App\Filament\Clinica\Resources\Financeiro\Acoes\MotivoAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

#[On('es-venda-atualizada')]
class RecebimentosRelationManager extends RelationManager
{
    protected static string $relationship = 'recebimentos';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Recebimentos';
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['forma', 'recebidoPor', 'estornadoPor']))
            ->paginated(false)
            ->columns([
                TextColumn::make('recebido_em')->label('Recebido em')->date('d/m/Y'),
                TextColumn::make('forma.nome')->label('Forma'),
                TextColumn::make('valor')->label('Valor')->money('BRL')->weight('semibold'),
                TextColumn::make('taxa')->label('Taxa')->money('BRL')->toggleable(),
                TextColumn::make('liquido')->label('Entra na conta')->money('BRL')->toggleable()
                    ->description(fn (Recebimento $record) => 'em '.$record->previsto_em->format('d/m/Y')),
                TextColumn::make('recebidoPor.name')->label('Por')->placeholder('—')->toggleable(),
                TextColumn::make('estado')->label('Situação')->badge()
                    ->state(fn (Recebimento $record) => $record->estornado_em ? 'Estornado' : 'Recebido')
                    ->color(fn (Recebimento $record) => $record->estornado_em ? 'gray' : 'success')
                    ->description(fn (Recebimento $record) => $record->estornado_em ? ($record->estornadoPor?->name ?? '—').' · '.$record->motivo_estorno : null),
            ])
            ->recordActions([
                MotivoAction::make('estornar', 'Recebimento estornado', fn (Recebimento $r, string $motivo) => VendaFluxo::estornar($r, auth()->user(), $motivo))
                    ->label('Estornar')->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->modalDescription('A parcela volta a ficar em aberto. O registro continua no histórico. Devolva o dinheiro ao paciente por fora do sistema.')
                    ->modalSubmitActionLabel('Estornar')
                    ->hidden(fn (Recebimento $record) => $record->estornado_em !== null),
            ])
            ->emptyStateHeading('Nada recebido ainda');
    }
}
