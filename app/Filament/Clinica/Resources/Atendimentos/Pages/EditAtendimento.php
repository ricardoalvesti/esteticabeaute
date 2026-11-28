<?php

namespace App\Filament\Clinica\Resources\Atendimentos\Pages;

use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAtendimento extends EditRecord
{
    protected static string $resource = AtendimentoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('Excluir'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return AtendimentoResource::getUrl('index');
    }
}
