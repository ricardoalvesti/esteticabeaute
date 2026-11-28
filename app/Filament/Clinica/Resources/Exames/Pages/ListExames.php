<?php

namespace App\Filament\Clinica\Resources\Exames\Pages;

use App\Domain\Exames\Models\Exame;
use App\Filament\Clinica\Resources\Exames\ExameResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListExames extends ListRecords
{
    protected static string $resource = ExameResource::class;

    protected static ?string $title = 'Catálogo de exames';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sugestoes')
                ->label('Carregar exames sugeridos')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading('Carregar exames sugeridos?')
                ->modalDescription('Adiciona uma lista de exames comuns que ainda não estão no catálogo. Você pode editar ou desativar qualquer um depois. A escolha dos exames é decisão da clínica e do responsável técnico.')
                ->action(function (): void {
                    $n = Exame::carregarSugestoes();

                    Notification::make()
                        ->title($n > 0 ? "{$n} exame(s) adicionado(s)" : 'Nenhum exame novo: o catálogo já tem todos os sugeridos')
                        ->success()
                        ->send();
                }),
            CreateAction::make()->label('Novo exame')->icon('heroicon-o-plus'),
        ];
    }
}
