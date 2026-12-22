<?php

namespace App\Filament\Clinica\Resources\Fiscal;

use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Fiscal\Canais\Nacional\PedidoCancelamento;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Fiscal\SituacaoNota;
use App\Filament\Clinica\Resources\Financeiro\Acoes\MotivoAction;
use App\Filament\Clinica\Resources\Financeiro\VendaResource;
use App\Filament\Clinica\Resources\Fiscal\Pages\ListNotasFiscais;
use App\Support\Fuso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** As notas emitidas. A nota nasce na venda; aqui se acompanha, baixa e cancela. */
class NotaFiscalResource extends Resource
{
    protected static ?string $model = NotaFiscal::class;

    protected static ?string $slug = 'notas-fiscais';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Notas fiscais';

    protected static ?string $modelLabel = 'nota fiscal';

    protected static ?string $pluralModelLabel = 'notas fiscais';

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::vende(auth()->user());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('venda.paciente'))
            ->columns([
                TextColumn::make('tipo')->label('Nota')->formatStateUsing(fn (NotaFiscal $record) => $record->tipo->sigla().' '.($record->canal === 'nacional' && $record->protocolo ? $record->protocolo : $record->numero))->weight('semibold'),
                TextColumn::make('venda.paciente.nome')->label('Paciente')->searchable()
                    ->description(fn (NotaFiscal $record) => 'Venda '.$record->venda->numero),
                TextColumn::make('created_at')->label('Data')->formatStateUsing(fn (NotaFiscal $record) => Fuso::local($record->created_at)->format('d/m/Y H:i'))->toggleable(),
                TextColumn::make('valor')->label('Valor')->money('BRL'),
                TextColumn::make('situacao')->label('Situação')->badge()
                    ->description(fn (NotaFiscal $record) => $record->cancelamento_pedido_em && $record->situacao === SituacaoNota::Autorizada ? 'Cancelamento pedido' : $record->motivo)
                    ->wrap(),
            ])
            ->defaultSort('id', 'desc')
            ->poll('10s')
            ->recordUrl(fn (NotaFiscal $record) => VendaResource::getUrl('view', ['record' => $record->venda_id]))
            ->recordActions([
                Action::make('pdf')->label('PDF')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->visible(fn (NotaFiscal $record) => $record->emitida_em !== null)
                    ->url(fn (NotaFiscal $record) => route('notas.pdf', $record->id), shouldOpenInNewTab: true),
                Action::make('xml')->label('XML')->icon(Heroicon::OutlinedCodeBracket)->color('gray')
                    ->visible(fn (NotaFiscal $record) => $record->xml_path !== null)
                    ->url(fn (NotaFiscal $record) => route('notas.xml', $record->id)),
                Action::make('reenviar')->label('Enviar de novo')->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (NotaFiscal $record) => $record->situacao === SituacaoNota::Rejeitada)
                    ->action(fn (NotaFiscal $record, Action $action) => Acoes\Tentar::fazer($action, fn () => NotaFluxo::reenviar($record, auth()->user()), 'Nota enviada de novo')),
                MotivoAction::make('cancelar', 'Cancelamento registrado', fn (NotaFiscal $nota, string $motivo, array $data) => NotaFluxo::cancelar($nota, auth()->user(), $motivo, $data['codigo'] ?? '9'))
                    ->label('Cancelar')
                    ->schema(fn (NotaFiscal $record) => array_values(array_filter([
                        $record->canal === 'nacional' ? Select::make('codigo')->label('Por que cancelar?')->options(PedidoCancelamento::MOTIVOS)->native(false)->required() : null,
                        TextInput::make('motivo')->label('Motivo')->required()->minLength(15)->maxLength(200),
                    ])))
                    ->modalHeading('Cancelar nota')
                    ->modalDescription('Explique o motivo (pelo menos 15 letras).')
                    ->modalSubmitActionLabel('Cancelar nota')->modalCancelActionLabel('Voltar')
                    ->visible(fn (NotaFiscal $record) => $record->situacao !== SituacaoNota::Cancelada && $record->situacao !== SituacaoNota::Enviando && ! $record->cancelamento_pedido_em),
            ])
            ->emptyStateHeading('Nenhuma nota aqui')
            ->emptyStateDescription('Toque em "Emitir nota" dentro de uma venda.');
    }

    public static function getPages(): array
    {
        return ['index' => ListNotasFiscais::route('/')];
    }
}
