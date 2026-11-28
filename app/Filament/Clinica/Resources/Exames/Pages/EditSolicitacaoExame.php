<?php

namespace App\Filament\Clinica\Resources\Exames\Pages;

use App\Filament\Clinica\Resources\Exames\SolicitacaoExameResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSolicitacaoExame extends EditRecord
{
    protected static string $resource = SolicitacaoExameResource::class;

    protected static ?string $title = 'Solicitação de exames';

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Excluir')];
    }

    protected function getRedirectUrl(): string
    {
        return SolicitacaoExameResource::getUrl('index');
    }
}
