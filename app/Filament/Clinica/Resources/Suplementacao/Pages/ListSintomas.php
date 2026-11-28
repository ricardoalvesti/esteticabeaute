<?php

namespace App\Filament\Clinica\Resources\Suplementacao\Pages;

use App\Domain\Suplementacao\Models\Sintoma;
use App\Filament\Clinica\Resources\Suplementacao\SintomaResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListSintomas extends ListRecords
{
    protected static string $resource = SintomaResource::class;

    protected static ?string $title = 'Sintomas';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sugestoes')
                ->label('Carregar sugestões')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Carregar sintomas e suplementos sugeridos?')
                ->modalDescription('Adiciona uma lista inicial de sintomas, suplementos e as associações entre eles (sem doses). Tudo pode ser editado ou desativado. As associações são apenas um ponto de partida: a clínica e o responsável técnico devem revisá-las antes de usar.')
                ->action(function (): void {
                    $n = Sintoma::carregarSugestoes();

                    Notification::make()
                        ->title($n > 0 ? "{$n} sintoma(s) adicionado(s)" : 'Nada novo: as sugestões já estão carregadas')
                        ->success()
                        ->send();
                }),
            CreateAction::make()->label('Novo sintoma')->icon('heroicon-o-plus'),
        ];
    }
}
