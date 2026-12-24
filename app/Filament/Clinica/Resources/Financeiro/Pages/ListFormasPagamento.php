<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Concerns\EmConfiguracoes;
use App\Filament\Clinica\Resources\Financeiro\FormaPagamentoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFormasPagamento extends ListRecords
{
    use EmConfiguracoes;

    protected static string $resource = FormaPagamentoResource::class;

    protected static ?string $title = 'Formas de pagamento';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Nova forma')->icon('heroicon-o-plus')];
    }
}
