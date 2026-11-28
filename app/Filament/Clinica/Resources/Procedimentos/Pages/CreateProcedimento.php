<?php

namespace App\Filament\Clinica\Resources\Procedimentos\Pages;

use App\Filament\Clinica\Resources\Procedimentos\ProcedimentoResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProcedimento extends CreateRecord
{
    protected static string $resource = ProcedimentoResource::class;

    protected static ?string $title = 'Novo procedimento';

    protected function getRedirectUrl(): string
    {
        return ProcedimentoResource::getUrl('index');
    }
}
