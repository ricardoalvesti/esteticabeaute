<?php

namespace App\Filament\Clinica\Resources\Financeiro\Pages;

use App\Filament\Clinica\Concerns\EmConfiguracoes;
use App\Filament\Clinica\Resources\Financeiro\FormaPagamentoResource;
use Filament\Resources\Pages\CreateRecord;

class CreateFormaPagamento extends CreateRecord
{
    use EmConfiguracoes;

    protected static string $resource = FormaPagamentoResource::class;

    protected static ?string $title = 'Nova forma de pagamento';

    protected function getRedirectUrl(): string
    {
        return FormaPagamentoResource::getUrl('index');
    }
}
