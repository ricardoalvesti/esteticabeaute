<?php

namespace App\Filament\Clinica\Resources\Pacientes\RelationManagers;

use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\PacientePacote;
use App\Domain\Financeiro\Models\SessaoConsumida;
use App\Domain\Financeiro\PacoteFluxo;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Financeiro\SituacaoPacote;
use App\Filament\Clinica\Resources\Financeiro\Acoes\MotivoAction;
use App\Filament\Clinica\Resources\Financeiro\VendaResource;
use App\Support\Fuso;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** Aba "Pacotes": as sessões que o paciente comprou, usou e ainda tem. */
class PacotesRelationManager extends RelationManager
{
    protected static string $relationship = 'pacotes';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedGift;

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return PermissoesFinanceiro::vende(auth()->user());
    }

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Pacotes';
    }

    /** Sessões que o paciente ainda pode usar hoje. */
    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $restam = PacientePacote::with('venda')->withCount('usosAtivos')->where('paciente_id', $ownerRecord->getKey())->get()
            ->filter(fn (PacientePacote $p) => $p->situacao() === SituacaoPacote::Ativo)
            ->sum(fn (PacientePacote $p) => $p->restantes());

        return $restam ? (string) $restam : null;
    }

    public function table(Table $table): Table
    {
        $ativo = fn (PacientePacote $record) => $record->situacao() === SituacaoPacote::Ativo;
        // Dá para mexer enquanto não foi cancelado nem encerrado.
        $aberto = fn (PacientePacote $record) => $record->venda->cancelada_em === null && $record->encerrado_em === null;

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('venda')->withCount('usosAtivos'))
            ->columns([
                TextColumn::make('nome')->label('Pacote')->weight('semibold')->description(fn (PacientePacote $record) => $record->procedimento_nome),
                TextColumn::make('uso')->label('Sessões')->state(fn (PacientePacote $record) => $record->usadas().' de '.$record->sessoes.' usadas')
                    ->description(fn (PacientePacote $record) => $ativo($record) ? ($record->restantes() === 1 ? 'Resta 1' : 'Restam '.$record->restantes()) : null),
                TextColumn::make('vence_em')->label('Validade')->date('d/m/Y')->placeholder('Não vence'),
                TextColumn::make('situacao')->label('Situação')->badge()->state(fn (PacientePacote $record) => $record->situacao())
                    ->description(fn (PacientePacote $record) => $record->motivo_encerramento),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                Action::make('baixa')->label('Dar baixa')->icon(Heroicon::OutlinedCheckCircle)->color('success')->button()
                    ->visible($ativo)
                    ->modalHeading('Dar baixa em sessões')
                    ->modalDescription('Ao marcar um atendimento como Realizado, a baixa já é automática. Use aqui para uma falta cobrada ou uma sessão feita antes de usar o sistema.')
                    ->modalSubmitActionLabel('Dar baixa')
                    ->schema([
                        TextInput::make('quantidade')->label('Quantas sessões')->integer()->default(1)->required()->minValue(1)
                            ->maxValue(fn (PacientePacote $record) => $record->restantes()),
                        DatePicker::make('dia')->label('Usadas em')->native(false)->displayFormat('d/m/Y')->required()
                            ->default(fn () => Fuso::hoje())->maxDate(fn () => Fuso::hoje()),
                    ])
                    ->action(self::fazer('Baixa registrada', fn (PacientePacote $p, array $d) => PacoteFluxo::darBaixa($p, Carbon::parse($d['dia']), auth()->user(), (int) $d['quantidade']))),
                Action::make('usos')->label('Ver usos')->icon(Heroicon::OutlinedListBullet)->color('gray')
                    ->modalHeading(fn (PacientePacote $record) => 'Usos de '.$record->nome)
                    ->modalContent(fn (PacientePacote $record) => view('filament.financeiro.usos-do-pacote', [
                        'usos' => $record->usos()->with(['atendimento', 'registradaPor', 'estornadaPor'])->reorder('id', 'desc')->get(),
                    ]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Fechar'),
                ActionGroup::make([
                    Action::make('desfazer')->label('Desfazer uma baixa')->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')
                        ->visible(fn (PacientePacote $record) => $aberto($record) && $record->usadas() > 0)
                        ->modalDescription('A sessão volta para o paciente. O registro continua no histórico.')
                        ->modalSubmitActionLabel('Desfazer')
                        ->schema([
                            Select::make('sessao')->label('Qual baixa')->native(false)->required()->selectablePlaceholder(false)
                                ->options(fn (PacientePacote $record) => self::baixas($record))
                                ->default(fn (PacientePacote $record) => array_key_first(self::baixas($record))),
                            TextInput::make('motivo')->label('Motivo')->required()->maxLength(200),
                        ])
                        ->action(self::fazer('Baixa desfeita', fn (PacientePacote $p, array $d) => PacoteFluxo::desfazer($p->usos()->findOrFail($d['sessao']), auth()->user(), $d['motivo']))),
                    Action::make('prorrogar')->label('Prorrogar')->icon(Heroicon::OutlinedCalendarDays)
                        ->authorize(fn () => PermissoesFinanceiro::administra(auth()->user()))
                        ->visible(fn (PacientePacote $record) => $aberto($record) && $record->vence_em !== null && $record->restantes() > 0)
                        ->modalSubmitActionLabel('Prorrogar')
                        ->schema([
                            DatePicker::make('ate')->label('Nova validade')->native(false)->displayFormat('d/m/Y')->required()
                                ->default(fn () => Fuso::hoje()->addMonthNoOverflow())->minDate(fn () => Fuso::hoje()),
                        ])
                        ->action(self::fazer('Validade atualizada', fn (PacientePacote $p, array $d) => PacoteFluxo::prorrogar($p, Carbon::parse($d['ate'])))),
                    MotivoAction::make('encerrar', 'Pacote encerrado', fn (PacientePacote $p, string $motivo) => PacoteFluxo::encerrar($p, auth()->user(), $motivo))
                        ->label('Encerrar')->icon(Heroicon::OutlinedNoSymbol)
                        ->visible(fn (PacientePacote $record) => $aberto($record) && $record->restantes() > 0)
                        ->modalDescription('As sessões que sobraram não poderão mais ser usadas. As parcelas não mudam: se o paciente não vai pagar o restante, dispense-as na venda.')
                        ->modalSubmitActionLabel('Encerrar'),
                    Action::make('venda')->label('Ver a venda')->icon(Heroicon::OutlinedShoppingBag)
                        ->url(fn (PacientePacote $record) => VendaResource::getUrl('view', ['record' => $record->venda_id])),
                ]),
            ])
            ->emptyStateHeading('Nenhum pacote ainda')
            ->emptyStateDescription('Venda um pacote na aba Financeiro, em "Nova venda".');
    }

    /** @return array<int, string> baixas ativas, da mais nova para a mais antiga */
    private static function baixas(PacientePacote $pacote): array
    {
        return $pacote->usosAtivos()->with('atendimento')->latest('id')->get()
            ->mapWithKeys(fn (SessaoConsumida $s) => [$s->id => $s->usada_em->format('d/m/Y').($s->atendimento ? ' · atendimento' : ' · dada à mão').' (nº '.$s->id.')'])->all();
    }

    /** @param Closure(PacientePacote, array<string, mixed>): mixed $fazer */
    private static function fazer(string $feito, Closure $fazer): Closure
    {
        return function (PacientePacote $record, array $data, Action $action) use ($feito, $fazer): void {
            try {
                $fazer($record, $data);
            } catch (VendaInvalida $e) {
                Notification::make()->title($e->getMessage())->danger()->send();
                $action->halt();
            }

            Notification::make()->title($feito)->success()->send();
        };
    }
}
