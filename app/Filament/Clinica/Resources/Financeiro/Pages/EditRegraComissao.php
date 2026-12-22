<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Resources\Financeiro\RegraComissaoResource;
use Filament\Resources\Pages\EditRecord;

class EditRegraComissao extends EditRecord
{
    protected static string $resource = RegraComissaoResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return RegraComissaoResource::preparar($data);
    }

    protected function getRedirectUrl(): string
    {
        return RegraComissaoResource::getUrl('index');
    }
}
