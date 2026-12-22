<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Domain\Financeiro\Models\Parcela;
use App\Filament\Clinica\Resources\Financeiro\ParcelaResource;
use App\Support\Fuso;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListParcelas extends ListRecords
{
    protected static string $resource = ParcelaResource::class;

    protected static ?string $title = 'A receber';

    public function getTabs(): array
    {
        return [
            'atrasadas' => Tab::make('Atrasadas')->badge(Parcela::atrasadas()->count() ?: null)->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query) => $query->atrasadas()),
            'semana' => Tab::make('Próximos 7 dias')
                ->modifyQueryUsing(fn (Builder $query) => $query->emAberto()->whereBetween('vencimento', [Fuso::hoje()->toDateString(), Fuso::hoje()->addDays(7)->toDateString()])),
            'aberto' => Tab::make('Em aberto')->modifyQueryUsing(fn (Builder $query) => $query->emAberto()),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'aberto';
    }
}
