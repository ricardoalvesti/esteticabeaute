<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Resources\Financeiro\DespesaResource;
use App\Support\Fuso;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListDespesas extends ListRecords
{
    protected static string $resource = DespesaResource::class;

    protected static ?string $title = 'Contas a pagar';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova despesa')->icon('heroicon-o-plus')];
    }

    public function getTabs(): array
    {
        return [
            'aberto' => Tab::make('Em aberto')->modifyQueryUsing(fn (Builder $query) => $query->emAberto()),
            'atrasadas' => Tab::make('Atrasadas')->modifyQueryUsing(fn (Builder $query) => $query->atrasadas()),
            'proximas' => Tab::make('Próximos 7 dias')->modifyQueryUsing(fn (Builder $query) => $query->emAberto()
                ->whereBetween('vencimento', [Fuso::hoje()->toDateString(), Fuso::hoje()->addDays(7)->toDateString()])),
            'pagas' => Tab::make('Pagas')->modifyQueryUsing(fn (Builder $query) => $query->pagas()),
            'canceladas' => Tab::make('Canceladas')->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('cancelada_em')),
        ];
    }
}
