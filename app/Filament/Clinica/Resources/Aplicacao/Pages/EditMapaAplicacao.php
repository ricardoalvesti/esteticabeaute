<?php

namespace App\Filament\Clinica\Resources\Aplicacao\Pages;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Filament\Clinica\Resources\Aplicacao\MapaAplicacaoResource;
use App\Filament\Clinica\Resources\Estoque\Acoes\EstoqueAviso;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditMapaAplicacao extends EditRecord
{
    protected static string $resource = MapaAplicacaoResource::class;

    protected static ?string $title = 'Mapa de aplicação';

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('Excluir')];
    }

    protected function getSavedNotification(): ?Notification
    {
        /** @var MapaAplicacao $mapa */
        $mapa = $this->getRecord();

        return ($aviso = parent::getSavedNotification()) ? EstoqueAviso::doMapa($aviso, $mapa) : null;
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
            $this->redirect(FichaResource::getUrl('view', ['record' => $ficha]));
        }
    }
}
