<?php

namespace App\Filament\Clinica\Resources\Financeiro\Acoes;

use App\Domain\Financeiro\DespesaFluxo;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Filament\Clinica\Componentes\CampoDinheiro;
use App\Filament\Clinica\Componentes\CampoForma;
use App\Support\Dinheiro;
use App\Support\Fuso;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/** Pagar uma conta: valor e data de hoje já vêm preenchidos. */
class PagarAction
{
    public static function make(): Action
    {
        return Action::make('pagar')->label('Pagar')->icon(Heroicon::OutlinedBanknotes)->color('success')->button()
            ->visible(fn (Despesa $record) => PermissoesFinanceiro::administra(auth()->user()) && $record->pago_em === null && $record->cancelada_em === null)
            ->modalHeading(fn (Despesa $record) => 'Pagar '.$record->descricao)
            ->modalSubmitActionLabel('Confirmar pagamento')
            ->modalWidth(Width::Large)
            ->schema([
                CampoDinheiro::make('valor')->label('Valor pago')->required()
                    ->default(fn (Despesa $record) => Dinheiro::paraBanco(Dinheiro::doBanco($record->valor)))
                    ->helperText('Mude se houve juros ou desconto.'),
                CampoForma::make()->required(false),
                DatePicker::make('data')->label('Pago em')->native(false)->displayFormat('d/m/Y')->required()
                    ->default(fn () => Fuso::hoje())->maxDate(fn () => Fuso::hoje()),
            ])
            ->action(function (Despesa $record, array $data, Action $action): void {
                try {
                    DespesaFluxo::pagar($record, Dinheiro::doBanco($data['valor']), isset($data['forma_pagamento_id']) ? (int) $data['forma_pagamento_id'] : null, Carbon::parse($data['data']), auth()->user());
                } catch (VendaInvalida $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Pagamento registrado')->success()->send();
            });
    }
}
