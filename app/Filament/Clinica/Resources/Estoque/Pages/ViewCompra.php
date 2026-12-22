<?php

namespace App\Filament\Clinica\Resources\Estoque\Pages;

use App\Domain\Estoque\CompraFluxo;
use App\Domain\Estoque\Models\Compra;
use App\Filament\Clinica\Resources\Estoque\CompraResource;
use App\Filament\Clinica\Resources\Financeiro\Acoes\MotivoAction;
use Filament\Resources\Pages\ViewRecord;
use Livewire\Attributes\On;

class ViewCompra extends ViewRecord
{
    protected static string $resource = CompraResource::class;

    public function getTitle(): string
    {
        return 'Compra de '.$this->getRecord()->data->format('d/m/Y');
    }

    #[On('es-venda-atualizada')]
    public function atualizar(): void
    {
        $this->record = $this->getRecord()->fresh();
    }

    protected function getHeaderActions(): array
    {
        return [
            MotivoAction::make('cancelar', 'Compra cancelada', fn (Compra $compra, string $motivo) => CompraFluxo::cancelar($compra, auth()->user(), $motivo))
                ->label('Cancelar compra')->outlined()
                ->modalDescription('A compra continua no histórico, com o motivo. O que entrou no estoque sai, o custo do produto volta ao anterior e as contas dela são canceladas, inclusive as já pagas: elas saem do resultado.')
                ->modalSubmitActionLabel('Cancelar compra')->modalCancelActionLabel('Voltar')
                ->hidden(fn (Compra $record) => $record->cancelada_em !== null),
        ];
    }
}
