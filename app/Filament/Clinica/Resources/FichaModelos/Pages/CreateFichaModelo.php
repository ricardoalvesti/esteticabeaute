<?php

namespace App\Filament\Clinica\Resources\FichaModelos\Pages;

use App\Domain\Fichas\ModelosPadrao;
use App\Filament\Clinica\Resources\FichaModelos\FichaModeloResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Arr;

class CreateFichaModelo extends CreateRecord
{
    protected static string $resource = FichaModeloResource::class;

    protected static ?string $title = 'Novo modelo de ficha';

    private array $procedimentos = [];

    /** Já começa com os textos comuns, para não partir do zero. */
    protected function afterFill(): void
    {
        $base = ModelosPadrao::definicoes()['toxina'];

        foreach (['termo_imagem', 'termo_profissional', 'termo_revogacao'] as $campo) {
            $this->data[$campo] = $base[$campo];
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->procedimentos = $data['procedimentos_ids'] ?? [];

        return Arr::except($data, 'procedimentos_ids') + ['opcoes' => [], 'produtos' => [], 'perguntas' => []];
    }

    protected function afterCreate(): void
    {
        FichaModeloResource::ligarProcedimentos($this->getRecord(), $this->procedimentos);
    }

    protected function getRedirectUrl(): string
    {
        return FichaModeloResource::getUrl('index');
    }
}
