<?php

namespace App\Filament\Clinica\Resources\Exames\Pages;

use App\Filament\Clinica\Resources\Financeiro\Concerns\EscondeCusto;
use App\Filament\Clinica\Resources\Exames\ExameResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditExame extends EditRecord
{
    use EscondeCusto;

    protected static string $resource = ExameResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Excluir')];
    }

    protected function getRedirectUrl(): string
    {
        return ExameResource::getUrl('index');
    }
}
