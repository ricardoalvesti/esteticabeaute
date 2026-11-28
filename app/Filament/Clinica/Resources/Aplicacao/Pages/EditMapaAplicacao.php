<?php

namespace App\Filament\Clinica\Resources\Aplicacao\Pages;

use App\Filament\Clinica\Resources\Aplicacao\MapaAplicacaoResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMapaAplicacao extends EditRecord
{
    protected static string $resource = MapaAplicacaoResource::class;

    protected static ?string $title = 'Mapa de aplicação';

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Excluir')];
    }

    protected function getRedirectUrl(): string
    {
        return MapaAplicacaoResource::getUrl('index');
    }
}
