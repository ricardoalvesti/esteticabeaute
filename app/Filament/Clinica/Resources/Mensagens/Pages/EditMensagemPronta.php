<?php

namespace App\Filament\Clinica\Resources\Mensagens\Pages;

use App\Filament\Clinica\Resources\Mensagens\MensagemProntaResource;
use Filament\Resources\Pages\EditRecord;

class EditMensagemPronta extends EditRecord
{
    protected static string $resource = MensagemProntaResource::class;

    protected static ?string $title = 'Editar mensagem';

    protected function getRedirectUrl(): string
    {
        return MensagemProntaResource::getUrl('index');
    }
}
