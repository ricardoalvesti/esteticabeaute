<?php

namespace App\Filament\Clinica\Resources\Mensagens\Pages;

use App\Filament\Clinica\Resources\Mensagens\MensagemProntaResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMensagemPronta extends CreateRecord
{
    protected static string $resource = MensagemProntaResource::class;

    protected static ?string $title = 'Nova mensagem';

    protected function getRedirectUrl(): string
    {
        return MensagemProntaResource::getUrl('index');
    }
}
