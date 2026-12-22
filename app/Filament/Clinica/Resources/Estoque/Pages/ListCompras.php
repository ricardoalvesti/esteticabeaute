<?php

namespace App\Filament\Clinica\Resources\Estoque\Pages;

use App\Filament\Clinica\Resources\Estoque\CompraResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListCompras extends ListRecords
{
    protected static string $resource = CompraResource::class;

    protected static ?string $title = 'Compras';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova compra')->icon('heroicon-o-plus')];
    }

    public function getTabs(): array
    {
        return [
            'todas' => Tab::make('Todas')->modifyQueryUsing(fn (Builder $query) => $query->ativas()),
            'canceladas' => Tab::make('Canceladas')->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('cancelada_em')),
        ];
    }
}
