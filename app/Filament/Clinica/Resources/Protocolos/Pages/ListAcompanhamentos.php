<?php

namespace App\Filament\Clinica\Resources\Protocolos\Pages;

use App\Filament\Clinica\Resources\Protocolos\AcompanhamentoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAcompanhamentos extends ListRecords
{
    protected static string $resource = AcompanhamentoResource::class;

    protected static ?string $title = 'Protocolos dos pacientes';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Iniciar protocolo')->icon('heroicon-o-plus')];
    }
}
