<?php

namespace App\Filament\Clinica\Resources\Aplicacao\Pages;

use App\Filament\Clinica\Resources\Aplicacao\MapaAplicacaoResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMapaAplicacao extends EditRecord
{
    protected static string $resource = MapaAplicacaoResource::class;

    protected static ?string $title = 'Mapa de aplicação';

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Excluir')];
    }

    protected function getRedirectUrl(): string
    {
        return MapaAplicacaoResource::getUrl('index');
    }

    /** Mapa de ficha é editado pela própria ficha, que controla a situação e quem pode. */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        if ($ficha = $this->getRecord()->ficha_id) {
            $this->redirect(\App\Filament\Clinica\Resources\Fichas\FichaResource::getUrl('view', ['record' => $ficha]));
        }
    }
}
