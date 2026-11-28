<?php

namespace App\Filament\Plataforma\Resources\Planos\Pages;

use App\Filament\Plataforma\Resources\Planos\PlanoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPlanos extends ListRecords
{
    protected static string $resource = PlanoResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Novo plano')->icon('heroicon-o-plus')];
    }
}
