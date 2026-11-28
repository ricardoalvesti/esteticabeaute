<?php

namespace App\Filament\Clinica\Resources\Equipe\Pages;

use App\Filament\Clinica\Resources\Equipe\EquipeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEquipe extends ListRecords
{
    protected static string $resource = EquipeResource::class;

    protected static ?string $title = 'Equipe';

    public function getSubheading(): ?string
    {
        return \App\Domain\Planos\LimitesDoPlano::resumoUsuarios(auth()->user()->conta->loadMissing('plano'));
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Novo usuário')->icon('heroicon-o-plus')];
    }
}
