<?php

namespace App\Filament\Clinica\Resources\Pacientes\RelationManagers;

use App\Domain\Financeiro\Models\Parcela;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Filament\Clinica\Resources\Financeiro\VendaResource;
use App\Support\Dinheiro;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Aba "Financeiro": o que o paciente comprou e o que ainda deve. */
class VendasRelationManager extends RelationManager
{
    protected static string $relationship = 'vendas';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedBanknotes;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return PermissoesFinanceiro::vende(auth()->user());
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Financeiro';
    }

    /** Quanto falta receber deste paciente; sem selo quando não deve nada. */
    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $saldo = Dinheiro::doBanco((string) Parcela::emAberto()
            ->whereHas('venda', fn ($query) => $query->where('paciente_id', $ownerRecord->getKey()))
            ->sum(DB::raw('valor - valor_recebido')));

        return $saldo > 0 ? Dinheiro::formatar($saldo) : null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['parcelas', 'itens']))
            ->columns(VendaResource::colunas(comPaciente: false))
            ->defaultSort('id', 'desc')
            ->headerActions([
                Action::make('novaVenda')->label('Nova venda')->icon(Heroicon::OutlinedPlusCircle)->color('accent')
                    ->url(fn () => VendaResource::getUrl('create', ['paciente' => $this->getOwnerRecord()->getKey()])),
            ])
            ->recordUrl(fn (Venda $record) => VendaResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Nenhuma venda ainda');
    }
}
