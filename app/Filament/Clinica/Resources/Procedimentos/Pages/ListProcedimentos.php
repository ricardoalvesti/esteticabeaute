<?php

namespace App\Filament\Clinica\Resources\Procedimentos\Pages;

use App\Filament\Clinica\Resources\Procedimentos\ProcedimentoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListProcedimentos extends ListRecords
{
    protected static string $resource = ProcedimentoResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Novo procedimento')->icon('heroicon-o-plus')];
    }
}
