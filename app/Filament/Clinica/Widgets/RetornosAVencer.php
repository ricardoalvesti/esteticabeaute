<?php

namespace App\Filament\Clinica\Widgets;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Support\Fuso;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Manutenções a combinar: retorno previsto vencido ou nos próximos 30 dias. Um toque abre o WhatsApp do paciente. */
class RetornosAVencer extends TableWidget
{
    protected static ?string $heading = 'Retornos para combinar';

    protected int|string|array $columnSpan = 1;

    protected static ?int $sort = 4;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Atendimento::query()
                    ->with(['paciente', 'procedimento'])
                    ->where('status', StatusAtendimento::Realizado->value)
                    ->whereNotNull('retorno_previsto_em')
                    ->where('retorno_previsto_em', '<=', Fuso::hoje()->addDays(30))
                    ->orderBy('retorno_previsto_em')
                    ->limit(8)
            )
            ->columns([
                TextColumn::make('retorno_previsto_em')->label('Retorno')->date('d/m/Y')->weight('semibold')
                    ->color(fn (Atendimento $r) => $r->retorno_previsto_em->lt(Fuso::agora()) ? 'danger' : null)
                    ->description(fn (Atendimento $r) => $r->retorno_previsto_em->lt(Fuso::agora()) ? 'atrasado' : null),
                TextColumn::make('paciente.nome')->label('Paciente')->description(fn (Atendimento $r) => $r->procedimento?->nome),
            ])
            ->recordActions([
                Action::make('whatsapp')->label('Chamar no WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('success')->iconButton()
                    ->visible(fn (Atendimento $r) => $r->paciente?->linkWhatsapp() !== null)
                    ->url(fn (Atendimento $r) => $r->paciente->linkWhatsapp(), shouldOpenInNewTab: true),
            ])
            ->paginated(false)
            ->emptyStateHeading('Nenhum retorno a combinar')
            ->emptyStateDescription('Quando um atendimento com manutenção for realizado, o retorno aparece aqui.')
            ->emptyStateIcon(Heroicon::OutlinedArrowPath);
    }
}
