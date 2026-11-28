<?php

namespace App\Filament\Clinica\Resources\Atendimentos\Pages;

use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
use Filament\Resources\Pages\CreateRecord;

class CreateAtendimento extends CreateRecord
{
    protected static string $resource = AtendimentoResource::class;

    protected static ?string $title = 'Novo atendimento';

    protected function getRedirectUrl(): string
    {
        return AtendimentoResource::getUrl('index');
    }
}
