<?php

namespace App\Filament\Clinica\Resources\Protocolos\Pages;

use App\Filament\Clinica\Resources\Protocolos\ProtocoloResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProtocolos extends ListRecords
{
    protected static string $resource = ProtocoloResource::class;

    protected static ?string $title = 'Protocolos';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Novo protocolo')->icon('heroicon-o-plus')];
    }
}
