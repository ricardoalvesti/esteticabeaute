<?php

namespace App\Filament\Clinica\Resources\Protocolos\RelationManagers;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Filament\Clinica\Resources\Financeiro\Acoes\CobrarNotificacao;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Sessões (atendimentos) geradas pelo protocolo, com a situação em um toque. */
class SessoesRelationManager extends RelationManager
{
    protected static string $relationship = 'atendimentos';

    protected static ?string $title = 'Sessões do protocolo';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('data_hora')->label('Quando')->dateTime('d/m/Y H:i')->weight('semibold'),
                TextColumn::make('etapa')->label('Etapa')->placeholder('—'),
                TextColumn::make('procedimento.nome')->label('Procedimento')->placeholder('—'),
                TextColumn::make('status')->label('Situação')->badge(),
                TextColumn::make('retorno_previsto_em')->label('Recomeçar em')->date('d/m/Y')->placeholder('—'),
            ])
            ->defaultSort('data_hora')
            ->paginated(false)
            ->headerActions([])
            ->recordActions([
                Action::make('realizado')->label('Realizado')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->visible(fn (Atendimento $r) => $r->status === StatusAtendimento::Agendado)
                    ->action(function (Atendimento $r): void {
                        $r->update(['status' => StatusAtendimento::Realizado]);
                        CobrarNotificacao::em(Notification::make()->title('Sessão realizada')->success(), $r)->send();
                    }),
                Action::make('faltou')->label('Faltou')->icon(Heroicon::OutlinedExclamationCircle)->color('warning')->iconButton()
                    ->visible(fn (Atendimento $r) => $r->status === StatusAtendimento::Agendado)
                    ->action(fn (Atendimento $r) => $r->update(['status' => StatusAtendimento::Faltou])),
            ]);
    }
}
