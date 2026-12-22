<?php

namespace App\Filament\Clinica\Resources\Atendimentos\Pages;

use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
use App\Filament\Clinica\Resources\Financeiro\Acoes\CobrarNotificacao;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateAtendimento extends CreateRecord
{
    protected static string $resource = AtendimentoResource::class;

    protected static ?string $title = 'Novo atendimento';

    protected function getCreatedNotification(): ?Notification
    {
        $aviso = parent::getCreatedNotification();

        return $aviso ? CobrarNotificacao::em($aviso, $this->record) : $aviso;
    }

    protected function getRedirectUrl(): string
    {
        return AtendimentoResource::getUrl('index');
    }
}
