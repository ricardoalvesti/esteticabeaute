<?php

namespace App\Filament\Clinica\Resources\Suplementacao\Pages;

use App\Filament\Clinica\Resources\Suplementacao\IndicacaoSuplementacaoResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditIndicacaoSuplementacao extends EditRecord
{
    protected static string $resource = IndicacaoSuplementacaoResource::class;

    protected static ?string $title = 'Indicação de suplementação';

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Excluir')];
    }

    protected function getRedirectUrl(): string
    {
        return IndicacaoSuplementacaoResource::getUrl('index');
    }
}
