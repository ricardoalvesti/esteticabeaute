<?php

namespace App\Filament\Clinica\Resources\Exames\Pages;

use App\Filament\Clinica\Resources\Exames\SolicitacaoExameResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSolicitacaoExame extends CreateRecord
{
    protected static string $resource = SolicitacaoExameResource::class;

    protected static ?string $title = 'Nova solicitação de exames';

    protected function getCreateFormAction(): \Filament\Actions\Action
    {
        return parent::getCreateFormAction()->label('Salvar solicitação');
    }

    protected function getRedirectUrl(): string
    {
        return SolicitacaoExameResource::getUrl('index');
    }
}
