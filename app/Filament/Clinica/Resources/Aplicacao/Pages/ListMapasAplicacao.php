<?php

namespace App\Filament\Clinica\Resources\Aplicacao\Pages;

use App\Filament\Clinica\Resources\Aplicacao\MapaAplicacaoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMapasAplicacao extends ListRecords
{
    protected static string $resource = MapaAplicacaoResource::class;

    protected static ?string $title = 'Mapa de aplicação';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Novo mapa')->icon('heroicon-o-plus')];
    }
}
