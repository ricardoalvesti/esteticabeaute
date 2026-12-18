<?php

namespace App\Filament\Clinica\Resources\Mensagens\Pages;

use App\Filament\Clinica\Resources\Mensagens\MensagemProntaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMensagensProntas extends ListRecords
{
    protected static string $resource = MensagemProntaResource::class;

    protected static ?string $title = 'Mensagens de WhatsApp';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova mensagem')];
    }
}
