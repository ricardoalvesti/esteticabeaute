<?php

namespace App\Filament\Clinica\Resources\Protocolos\Pages;

use App\Filament\Clinica\Resources\Protocolos\ProtocoloResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProtocolo extends CreateRecord
{
    protected static string $resource = ProtocoloResource::class;

    protected static ?string $title = 'Novo protocolo';

    protected function getRedirectUrl(): string
    {
        return ProtocoloResource::getUrl('index');
    }
}
