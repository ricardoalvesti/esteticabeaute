<?php

namespace App\Filament\Clinica\Resources\Financeiro\Acoes;

use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\FormaPagamento;
use App\Domain\Financeiro\Models\Parcela;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Financeiro\VendaFluxo;
use App\Filament\Clinica\Componentes\CampoDinheiro;
use App\Filament\Clinica\Componentes\CampoForma;
use App\Support\Dinheiro;
use App\Support\Fuso;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Receber uma parcela: saldo, primeira forma e a data de hoje já vêm preenchidos. */
class ReceberAction
{
    public static function make(): Action
    {
        return Action::make('receber')
            ->label('Receber')
            ->icon(Heroicon::OutlinedBanknotes)
            ->color('success')
            ->button()
            ->visible(fn (Parcela $record) => PermissoesFinanceiro::vende(auth()->user()) && $record->venda->cancelada_em === null && $record->saldo() > 0)
            ->modalHeading(fn (Parcela $record) => 'Receber de '.$record->venda->paciente?->nome)
            ->modalSubmitActionLabel('Confirmar recebimento')
            ->modalWidth(Width::Large)
            ->schema([
                Hidden::make('chave')->default(fn () => (string) Str::uuid()),
                CampoDinheiro::make('valor')->label('Valor recebido')->required()
                    ->default(fn (Parcela $record) => Dinheiro::paraBanco($record->saldo()))
                    ->helperText('Pode ser só uma parte: o resto continua em aberto.'),
                CampoForma::make()->default(fn () => FormaPagamento::ativas()->value('id')),
                DatePicker::make('data')->label('Recebido em')->native(false)->displayFormat('d/m/Y')->required()
                    ->default(fn () => Fuso::hoje())->maxDate(fn () => Fuso::hoje()),
            ])
            ->action(function (Parcela $record, array $data, Action $action, $livewire): void {
                try {
                    VendaFluxo::receber($record, Dinheiro::doBanco($data['valor']), FormaPagamento::findOrFail($data['forma_pagamento_id']), Carbon::parse($data['data']), auth()->user(), $data['chave']);
                } catch (VendaInvalida $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                    $action->halt();
                }

                Notification::make()->title('Recebimento registrado')->success()->send();
                $livewire->dispatch('es-venda-atualizada');
            });
    }
}
