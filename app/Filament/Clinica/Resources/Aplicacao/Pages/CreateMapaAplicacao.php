<?php

namespace App\Filament\Clinica\Resources\Aplicacao\Pages;

use App\Filament\Clinica\Resources\Aplicacao\MapaAplicacaoResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMapaAplicacao extends CreateRecord
{
    protected static string $resource = MapaAplicacaoResource::class;

    protected static ?string $title = 'Novo mapa de aplicação';

    protected function getCreateFormAction(): \Filament\Actions\Action
    {
        return parent::getCreateFormAction()->label('Salvar mapa');
    }

    protected function getRedirectUrl(): string
    {
        return MapaAplicacaoResource::getUrl('index');
    }
}
