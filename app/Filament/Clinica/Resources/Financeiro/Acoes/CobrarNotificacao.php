<?php

namespace App\Filament\Clinica\Resources\Financeiro\Acoes;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Filament\Clinica\Resources\Financeiro\VendaResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/** Aviso de atendimento realizado: conta a sessão do pacote ou, se não houver, oferece Cobrar a quem vende. */
class CobrarNotificacao
{
    public static function em(Notification $notificacao, Atendimento $atendimento): Notification
    {
        if ($atendimento->status !== StatusAtendimento::Realizado) {
            return $notificacao;
        }

        if ($sessao = $atendimento->sessao()->first()) {
            return $notificacao->seconds(12)->body(trim($notificacao->getBody().' '.$sessao->frase()));
        }

        if (! PermissoesFinanceiro::vende(auth()->user())
            || $atendimento->vendaAtiva()->exists()) {
            return $notificacao;
        }

        return $notificacao->seconds(12)->actions([
            Action::make('cobrar')->label('Cobrar')->button()->color('success')->url(VendaResource::urlCobrar($atendimento)),
        ]);
    }
}
