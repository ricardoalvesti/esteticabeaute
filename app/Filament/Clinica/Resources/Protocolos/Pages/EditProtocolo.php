<?php

namespace App\Filament\Clinica\Resources\Protocolos\Pages;

use App\Filament\Clinica\Resources\Protocolos\ProtocoloResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditProtocolo extends EditRecord
{
    protected static string $resource = ProtocoloResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('Excluir')
                ->before(function (DeleteAction $action, $record) {
                    // Protocolo já usado em acompanhamentos não pode sumir: desative-o.
                    if ($record->acompanhamentos()->exists()) {
                        \Filament\Notifications\Notification::make()->title('Este protocolo já foi usado')
                            ->body('Para não perder o histórico, desmarque "Ativo" em vez de excluir.')->danger()->send();
                        $action->cancel();
                    }
                }),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return ProtocoloResource::getUrl('index');
    }
}
