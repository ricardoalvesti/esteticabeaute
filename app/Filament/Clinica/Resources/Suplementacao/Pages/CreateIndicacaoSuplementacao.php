<?php

namespace App\Filament\Clinica\Resources\Suplementacao\Pages;

use App\Filament\Clinica\Resources\Suplementacao\IndicacaoSuplementacaoResource;
use Filament\Resources\Pages\CreateRecord;

class CreateIndicacaoSuplementacao extends CreateRecord
{
    protected static string $resource = IndicacaoSuplementacaoResource::class;

    protected static ?string $title = 'Nova indicação de suplementação';

    protected function getCreateFormAction(): \Filament\Actions\Action
    {
        return parent::getCreateFormAction()->label('Salvar indicação');
    }

    protected function getRedirectUrl(): string
    {
        return IndicacaoSuplementacaoResource::getUrl('index');
    }
}
