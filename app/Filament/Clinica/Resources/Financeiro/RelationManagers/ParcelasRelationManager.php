<?php

namespace App\Filament\Clinica\Resources\Financeiro\RelationManagers;

use App\Domain\Financeiro\Models\Parcela;
use App\Filament\Clinica\Resources\Financeiro\Acoes\DispensarAction;
use App\Filament\Clinica\Resources\Financeiro\Acoes\ReceberAction;
use App\Support\Dinheiro;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\On;

#[On('es-venda-atualizada')]
class ParcelasRelationManager extends RelationManager
{
    protected static string $relationship = 'parcelas';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Parcelas';
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['venda.paciente', 'dispensadaPor']))
            ->paginated(false)
            ->columns([
                TextColumn::make('numero')->label('Parcela'),
                TextColumn::make('vencimento')->label('Vencimento')->date('d/m/Y'),
                TextColumn::make('valor')->label('Valor')->money('BRL'),
                TextColumn::make('saldo')->label('Falta receber')->state(fn (Parcela $record) => Dinheiro::formatar($record->saldo())),
                TextColumn::make('situacao')->label('Situação')->badge()->state(fn (Parcela $record) => $record->situacao())
                    ->description(fn (Parcela $record) => $record->dispensada_em ? 'Dispensado '.Dinheiro::formatar(Dinheiro::doBanco($record->valor_dispensado)).' · '.($record->dispensadaPor?->name ?? '—').' · '.$record->motivo_dispensa : null),
            ])
            ->recordActions([ReceberAction::make(), DispensarAction::make()])
            ->emptyStateHeading('Cortesia: nada a receber');
    }
}
