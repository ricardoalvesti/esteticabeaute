<?php

namespace App\Filament\Plataforma\Resources\Clinicas\Pages;

use App\Filament\Plataforma\Resources\Clinicas\ClinicaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListClinicas extends ListRecords
{
    protected static string $resource = ClinicaResource::class;

    protected static ?string $title = 'Clínicas';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova clínica')->icon('heroicon-o-plus')];
    }
}
