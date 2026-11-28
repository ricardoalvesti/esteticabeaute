<?php

namespace App\Filament\Clinica\Resources\Suplementacao\Pages;

use App\Filament\Clinica\Resources\Suplementacao\SuplementoResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSuplemento extends EditRecord
{
    protected static string $resource = SuplementoResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Excluir')];
    }

    protected function getRedirectUrl(): string
    {
        return SuplementoResource::getUrl('index');
    }
}
