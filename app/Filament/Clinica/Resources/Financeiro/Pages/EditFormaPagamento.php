<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Concerns\EmConfiguracoes;
use App\Filament\Clinica\Resources\Financeiro\FormaPagamentoResource;
use Filament\Resources\Pages\EditRecord;

class EditFormaPagamento extends EditRecord
{
    use EmConfiguracoes;

    protected static string $resource = FormaPagamentoResource::class;

    protected static ?string $title = 'Editar forma de pagamento';

    protected function getRedirectUrl(): string
    {
        return FormaPagamentoResource::getUrl('index');
    }
}
