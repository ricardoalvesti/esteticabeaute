<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\VendaFluxo;
use App\Filament\Clinica\Resources\Financeiro\Acoes\MotivoAction;
use App\Filament\Clinica\Resources\Financeiro\VendaResource;
use App\Filament\Clinica\Resources\Fiscal\Acoes\EmitirNotaAction;
use Filament\Resources\Pages\ViewRecord;
use Livewire\Attributes\On;

class ViewVenda extends ViewRecord
{
    protected static string $resource = VendaResource::class;

    public function getTitle(): string
    {
        return 'Venda nº '.$this->getRecord()->numero;
    }

    /** Recebeu, estornou ou cancelou: o resumo do topo acompanha. */
    #[On('es-venda-atualizada')]
    public function atualizar(): void
    {
        $this->record = $this->getRecord()->fresh();
    }

    protected function getHeaderActions(): array
    {
        return [
            EmitirNotaAction::make(),
            MotivoAction::make('cancelar', 'Venda cancelada', fn (Venda $venda, string $motivo) => VendaFluxo::cancelar($venda, auth()->user(), $motivo))
                ->label('Cancelar venda')->outlined()
                ->modalDescription('A venda continua no histórico, com o motivo. O atendimento pode ser cobrado de novo.')
                ->modalSubmitActionLabel('Cancelar venda')->modalCancelActionLabel('Voltar')
                ->hidden(fn (Venda $record) => $record->cancelada_em !== null),
        ];
    }
}
