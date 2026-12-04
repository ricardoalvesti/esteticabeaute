<?php

namespace App\Filament\Clinica\Resources\Atendimentos\Pages;

use App\Domain\Atendimentos\StatusAtendimento;
use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
use App\Support\Fuso;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListAtendimentos extends ListRecords
{
    protected static string $resource = AtendimentoResource::class;

    protected static ?string $title = 'Agenda e atendimentos';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Novo atendimento')->icon('heroicon-o-plus'),
        ];
    }

    /** Abas prontas para as perguntas do dia a dia: o que é hoje, o que vem aí e o que já foi feito. */
    public function getTabs(): array
    {
        return [
            'hoje' => Tab::make('Hoje')
                ->icon('heroicon-o-sun')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereDate('data_hora', Fuso::hoje())),
            'proximos' => Tab::make('Próximos')
                ->icon('heroicon-o-clock')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', StatusAtendimento::Agendado->value)->where('data_hora', '>=', Fuso::agora())->reorder('data_hora')),
            'realizados' => Tab::make('Realizados')
                ->icon('heroicon-o-check-circle')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', StatusAtendimento::Realizado->value)),
            'todos' => Tab::make('Todos'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'hoje';
    }
}
