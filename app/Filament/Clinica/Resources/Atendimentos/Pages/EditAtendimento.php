<?php

namespace App\Filament\Clinica\Resources\Atendimentos\Pages;

use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
use App\Filament\Clinica\Resources\Financeiro\Acoes\CobrarNotificacao;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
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

    protected function getSavedNotification(): ?Notification
    {
        $aviso = parent::getSavedNotification();

        return $aviso && $this->record->wasChanged(['status', 'procedimento_id', 'paciente_id']) ? CobrarNotificacao::em($aviso, $this->record) : $aviso;
    }

    protected function getRedirectUrl(): string
    {
        return AtendimentoResource::getUrl('index');
    }
}
