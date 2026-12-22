<?php

namespace App\Filament\Clinica\Resources\Aplicacao\Pages;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Filament\Clinica\Resources\Aplicacao\MapaAplicacaoResource;
use App\Filament\Clinica\Resources\Estoque\Acoes\EstoqueAviso;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateMapaAplicacao extends CreateRecord
{
    protected static string $resource = MapaAplicacaoResource::class;

    protected static ?string $title = 'Novo mapa de aplicação';

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label('Salvar mapa');
    }

    protected function getCreatedNotification(): ?Notification
    {
        /** @var MapaAplicacao $mapa */
        $mapa = $this->getRecord();

        return ($aviso = parent::getCreatedNotification()) ? EstoqueAviso::doMapa($aviso, $mapa) : null;
    }

    protected function getRedirectUrl(): string
    {
        return MapaAplicacaoResource::getUrl('index');
    }
}
