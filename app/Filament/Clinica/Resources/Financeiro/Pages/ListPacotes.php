<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Resources\Financeiro\PacoteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPacotes extends ListRecords
{
    protected static string $resource = PacoteResource::class;

    protected static ?string $title = 'Pacotes de sessões';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Novo pacote')->icon('heroicon-o-plus')];
    }
}
