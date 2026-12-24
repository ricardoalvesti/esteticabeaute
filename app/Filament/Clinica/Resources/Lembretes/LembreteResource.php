<?php

namespace App\Filament\Clinica\Resources\Lembretes;

use App\Domain\Lembretes\Models\Lembrete;
use App\Filament\Clinica\Resources\Lembretes\Pages\ListLembretes;
use App\Support\Fuso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Fila de lembretes. Os de WhatsApp saem com um toque; os de e-mail saem sozinhos. */
class LembreteResource extends Resource
{
    protected static ?string $model = Lembrete::class;

    protected static ?string $slug = 'lembretes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'Atendimento';

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'lembrete';

    protected static ?string $pluralModelLabel = 'lembretes';

    protected static ?string $navigationLabel = 'Lembretes';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Lembrete::where('canal', Lembrete::CANAL_WHATSAPP)->where('status', Lembrete::PENDENTE)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Lembretes de WhatsApp para enviar';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['paciente', 'atendimento']))
            ->columns([
                TextColumn::make('created_at')->label('Gerado em')->dateTime('d/m H:i')->timezone(Fuso::nome())->sortable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('paciente.nome')->label('Paciente')->searchable()->weight('semibold')
                    ->description(fn (Lembrete $r) => $r->tipo === Lembrete::TIPO_SESSAO
                        ? 'Sessão em '.$r->atendimento?->data_hora?->format('d/m H:i')
                        : 'Retorno previsto '.$r->atendimento?->retorno_previsto_em?->format('d/m/Y')),
                TextColumn::make('tipo')->label('Tipo')->badge()->color('gray')
                    ->formatStateUsing(fn ($state) => $state === Lembrete::TIPO_SESSAO ? 'Sessão' : 'Retorno'),
                TextColumn::make('canal')->label('Canal')->badge()
                    ->color(fn ($state) => $state === Lembrete::CANAL_WHATSAPP ? 'success' : 'info')
                    ->formatStateUsing(fn ($state) => $state === Lembrete::CANAL_WHATSAPP ? 'WhatsApp' : 'E-mail'),
                TextColumn::make('status')->label('Situação')->badge()
                    ->color(fn ($state) => match ($state) {
                        Lembrete::ENVIADO => 'success', Lembrete::FALHOU => 'danger', Lembrete::IGNORADO => 'gray', default => 'warning',
                    })
                    ->formatStateUsing(fn ($state) => match ($state) {
                        Lembrete::ENVIADO => 'Enviado', Lembrete::FALHOU => 'Falhou', Lembrete::IGNORADO => 'Ignorado', default => 'Para enviar',
                    }),
                TextColumn::make('mensagem')->label('Mensagem')->limit(60)->tooltip(fn (Lembrete $r) => $r->mensagem)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->default(Lembrete::PENDENTE)
                    ->options([Lembrete::PENDENTE => 'Para enviar', Lembrete::ENVIADO => 'Enviados', Lembrete::FALHOU => 'Falharam', Lembrete::IGNORADO => 'Ignorados']),
                SelectFilter::make('canal')->label('Canal')
                    ->options([Lembrete::CANAL_WHATSAPP => 'WhatsApp', Lembrete::CANAL_EMAIL => 'E-mail']),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordUrl(null)
            ->emptyStateHeading('Nenhum lembrete aqui')
            ->emptyStateDescription('Ligue os lembretes em Administração → Configurações → Lembretes. A fila é montada de hora em hora.')
            ->recordActions([
                // Um toque: abre o WhatsApp com a mensagem pronta e já marca como enviado.
                Action::make('whatsapp')
                    ->label('Enviar no WhatsApp')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->color('success')
                    ->visible(fn (Lembrete $r) => $r->canal === Lembrete::CANAL_WHATSAPP && $r->status !== Lembrete::ENVIADO && $r->linkWhatsapp() !== null)
                    ->url(fn (Lembrete $r) => route('lembretes.whatsapp', $r), shouldOpenInNewTab: true),
                // E-mail que falhou (ex.: servidor de envio fora do ar): volta para a fila e sai na próxima rodada.
                Action::make('tentarDeNovo')
                    ->label('Tentar de novo')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('warning')
                    ->visible(fn (Lembrete $r) => $r->canal === Lembrete::CANAL_EMAIL && $r->status === Lembrete::FALHOU)
                    ->tooltip(fn (Lembrete $r) => $r->erro)
                    ->action(fn (Lembrete $r) => $r->update(['status' => Lembrete::PENDENTE, 'erro' => null])),
                Action::make('ignorar')
                    ->label('Ignorar')
                    ->icon(Heroicon::OutlinedXMark)
                    ->color('gray')
                    ->iconButton()
                    ->visible(fn (Lembrete $r) => in_array($r->status, [Lembrete::PENDENTE, Lembrete::FALHOU], true))
                    ->action(fn (Lembrete $r) => $r->update(['status' => Lembrete::IGNORADO])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLembretes::route('/')];
    }
}
