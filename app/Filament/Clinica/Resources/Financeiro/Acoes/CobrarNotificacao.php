<?php

namespace App\Filament\Clinica\Resources\Financeiro\Acoes;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Filament\Clinica\Resources\Financeiro\VendaResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/** Põe o botão Cobrar no aviso de atendimento realizado, para quem vende e se ainda não foi cobrado. */
class CobrarNotificacao
{
    public static function em(Notification $notificacao, Atendimento $atendimento): Notification
    {
        if ($atendimento->status !== StatusAtendimento::Realizado
            || ! PermissoesFinanceiro::vende(auth()->user())
            || $atendimento->vendaAtiva()->exists()) {
            return $notificacao;
        }

        return $notificacao->seconds(12)->actions([
            Action::make('cobrar')->label('Cobrar')->button()->color('success')->url(VendaResource::urlCobrar($atendimento)),
        ]);
    }
}
