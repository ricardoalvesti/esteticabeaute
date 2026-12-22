<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Resources\Financeiro\VendaResource;
use App\Support\Fuso;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListVendas extends ListRecords
{
    protected static string $resource = VendaResource::class;

    protected static ?string $title = 'Vendas';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova venda')->icon('heroicon-o-plus')];
    }

    public function getTabs(): array
    {
        return [
            'hoje' => Tab::make('Hoje')->modifyQueryUsing(fn (Builder $query) => $query->ativas()->whereDate('data', Fuso::hoje())),
            'aberto' => Tab::make('Em aberto')->modifyQueryUsing(fn (Builder $query) => $query->emAberto()),
            'todas' => Tab::make('Todas')->modifyQueryUsing(fn (Builder $query) => $query->ativas()),
            'canceladas' => Tab::make('Canceladas')->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('cancelada_em')),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'hoje';
    }
}
