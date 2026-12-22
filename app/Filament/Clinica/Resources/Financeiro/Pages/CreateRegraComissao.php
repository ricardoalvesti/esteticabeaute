<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Resources\Financeiro\RegraComissaoResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRegraComissao extends CreateRecord
{
    protected static string $resource = RegraComissaoResource::class;

    protected static ?string $title = 'Nova regra';

    protected static bool $canCreateAnother = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return RegraComissaoResource::preparar($data);
    }

    protected function getRedirectUrl(): string
    {
        return RegraComissaoResource::getUrl('index');
    }
}
