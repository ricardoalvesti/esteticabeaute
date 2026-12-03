<?php

namespace App\Filament\Clinica\Resources\FichaModelos\Pages;

use App\Filament\Clinica\Resources\FichaModelos\FichaModeloResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Arr;

class EditFichaModelo extends EditRecord
{
    protected static string $resource = FichaModeloResource::class;

    private array $procedimentos = [];

    public function getSubheading(): ?string
    {
        return 'Ao salvar, vale para as próximas fichas. As já criadas guardam o texto da época.';
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['procedimentos_ids'] = $this->getRecord()->procedimentos()->pluck('id')->all();

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->procedimentos = $data['procedimentos_ids'] ?? [];

        return Arr::except($data, 'procedimentos_ids');
    }

    protected function afterSave(): void
    {
        FichaModeloResource::ligarProcedimentos($this->getRecord(), $this->procedimentos);
    }
}
