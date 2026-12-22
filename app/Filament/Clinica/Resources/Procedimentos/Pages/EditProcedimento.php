<?php

namespace App\Filament\Clinica\Resources\Procedimentos\Pages;

use App\Domain\Financeiro\PacoteFluxo;
use App\Filament\Clinica\Resources\Financeiro\Concerns\EscondeCusto;
use App\Filament\Clinica\Resources\Procedimentos\ProcedimentoResource;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditProcedimento extends EditRecord
{
    use EscondeCusto;

    protected static string $resource = ProcedimentoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->label('Excluir')->before(function (DeleteAction $action): void {
                if (PacoteFluxo::usaProcedimento($this->record->id)) {
                    Notification::make()->title('Este procedimento está em um pacote')->body('Para tirá-lo das listas sem perder as sessões vendidas, desmarque "Ativo".')->danger()->persistent()->send();
                    $action->halt();
                }
            }),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return ProcedimentoResource::getUrl('index');
    }
}
