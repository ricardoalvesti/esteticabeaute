<?php

namespace App\Filament\Clinica\Resources\Financeiro;

use App\Domain\Estoque\Models\Fornecedor;
use App\Domain\Financeiro\DespesaFluxo;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\CategoriaDespesa;
use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Filament\Clinica\Componentes\CampoDinheiro;
use App\Filament\Clinica\Componentes\CampoForma;
use App\Filament\Clinica\Resources\Financeiro\Acoes\PagarAction;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreateDespesa;
use App\Filament\Clinica\Resources\Financeiro\Pages\ListDespesas;
use App\Support\Dinheiro;
use App\Support\Fuso;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** O que a clínica tem a pagar e o que já pagou. Não se edita: errou, cancela e lança de novo. */
class DespesaResource extends Resource
{
    protected static ?string $model = Despesa::class;

    protected static ?string $slug = 'a-pagar';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'A pagar';

    protected static ?string $modelLabel = 'despesa';

    protected static ?string $pluralModelLabel = 'contas a pagar';

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::administra(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Despesa')->icon(Heroicon::OutlinedReceiptPercent)->columns(['default' => 1, 'md' => 2])->schema([
                TextInput::make('descricao')->label('Descrição')->required()->maxLength(200)->autofocus()->placeholder('Ex.: Aluguel da sala'),
                Select::make('categoria_id')->label('Categoria')->required()->searchable()
                    ->options(fn () => CategoriaDespesa::query()->where('ativo', true)->orderBy('ordem')->orderBy('nome')->pluck('nome', 'id'))
                    ->createOptionForm([CategoriaDespesaResource::campoNome()])
                    ->createOptionUsing(fn (array $data) => CategoriaDespesa::create($data)->getKey()),
                CampoDinheiro::make('valor')->label('Valor')->required(),
                DatePicker::make('vencimento')->label('Vencimento')->native(false)->displayFormat('d/m/Y')->required()->default(fn () => Fuso::hoje()),
                Toggle::make('ja_paga')->label('Já foi paga')->live()->columnSpanFull(),
                DatePicker::make('pago_em')->label('Pago em')->native(false)->displayFormat('d/m/Y')->required()
                    ->default(fn () => Fuso::hoje())->maxDate(fn () => Fuso::hoje())->visible(fn (Get $get) => (bool) $get('ja_paga')),
                CampoForma::make()->required(false)->visible(fn (Get $get) => (bool) $get('ja_paga')),
            ]),
            Section::make('Mais opções')->collapsed()->columns(['default' => 1, 'md' => 2])->schema([
                TextInput::make('vezes')->label('Repetir por')->suffix('meses')->integer()->default(1)->minValue(1)->maxValue(DespesaFluxo::MAX_VEZES)->required()
                    ->helperText('Para contas fixas, como aluguel. Cada mês vira uma conta.'),
                Select::make('fornecedor_id')->label('Fornecedor')->searchable()
                    ->options(fn () => Fornecedor::query()->where('ativo', true)->orderBy('nome')->pluck('nome', 'id')),
                Textarea::make('observacoes')->label('Observações')->rows(2)->maxLength(1000)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['categoria', 'fornecedor']))
            ->columns([
                TextColumn::make('vencimento')->label('Vencimento')->date('d/m/Y')->sortable(),
                TextColumn::make('descricao')->label('Despesa')->searchable()->weight('semibold')
                    ->description(fn (Despesa $record) => implode(' · ', array_filter([
                        $record->categoria->nome, $record->fornecedor?->nome, $record->parcelas > 1 ? "{$record->parcela} de {$record->parcelas}" : null,
                    ]))),
                TextColumn::make('situacao')->label('Situação')->badge()->state(fn (Despesa $record) => $record->situacao()),
                TextColumn::make('valor')->label('Valor')->money('BRL')->weight('semibold')->summarize(self::total('valor')),
                TextColumn::make('pago_em')->label('Pago em')->date('d/m/Y')->placeholder('—')->toggleable(),
                TextColumn::make('valor_pago')->label('Valor pago')->money('BRL')->weight('semibold')->placeholder('—')
                    ->visible(fn ($livewire) => $livewire->activeTab === 'pagas')->summarize(self::total('valor_pago')),
            ])
            ->defaultSort(fn ($query, $livewire) => $livewire->activeTab === 'pagas' ? $query->orderByDesc('pago_em') : $query->orderBy('vencimento'))
            ->recordUrl(null)
            ->recordActions([PagarAction::make(), self::detalhes(), self::estornar(), self::cancelar()])
            ->emptyStateHeading('Nenhuma conta aqui')
            ->emptyStateDescription('Toque em "Nova despesa". As compras entram sozinhas.');
    }

    private static function total(string $coluna): Summarizer
    {
        return Summarizer::make()->label('Total')->using(fn ($query) => Dinheiro::formatar(Dinheiro::doBanco((string) $query->sum($coluna))));
    }

    /** Observação e motivo do cancelamento, que não cabem na lista. */
    private static function detalhes(): Action
    {
        return Action::make('detalhes')->label('Detalhes')->color('gray')
            ->visible(fn (Despesa $record) => filled($record->observacoes) || $record->cancelada_em !== null)
            ->modalHeading(fn (Despesa $record) => $record->descricao)->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
            ->modalDescription(fn (Despesa $record) => implode(' · ', array_filter([
                $record->observacoes,
                $record->cancelada_em ? 'Cancelada em '.Fuso::local($record->cancelada_em)->format('d/m/Y').': '.$record->motivo_cancelamento : null,
            ])));
    }

    private static function estornar(): Action
    {
        return Action::make('estornar')->label('Estornar')->color('danger')->requiresConfirmation()
            ->visible(fn (Despesa $record) => $record->pago_em !== null && $record->cancelada_em === null)
            ->modalHeading('Estornar pagamento')->modalDescription('A conta volta a ficar em aberto. O pagamento desfeito fica no histórico.')
            ->schema([TextInput::make('motivo')->label('Motivo')->required()->maxLength(200)])
            ->action(fn (Despesa $record, array $data, Action $action) => self::tentar($action, 'Pagamento estornado',
                fn () => DespesaFluxo::estornarPagamento($record, auth()->user(), $data['motivo'])));
    }

    private static function cancelar(): Action
    {
        return Action::make('cancelar')->label('Cancelar')->color('danger')->requiresConfirmation()
            ->visible(fn (Despesa $record) => $record->pago_em === null && $record->cancelada_em === null && $record->compra_id === null && $record->fechamento_id === null)
            ->modalHeading('Cancelar despesa')->modalSubmitActionLabel('Cancelar despesa')->modalCancelActionLabel('Voltar')
            ->schema([
                TextInput::make('motivo')->label('Motivo')->required()->maxLength(200),
                Toggle::make('proximas')->label('Cancelar também as próximas desta série')->visible(fn (Despesa $record) => $record->parcela < $record->parcelas),
            ])
            ->action(fn (Despesa $record, array $data, Action $action) => self::tentar($action, 'Despesa cancelada',
                fn () => DespesaFluxo::cancelar($record, auth()->user(), $data['motivo'], (bool) ($data['proximas'] ?? false))));
    }

    private static function tentar(Action $action, string $feito, Closure $fazer): void
    {
        try {
            $fazer();
        } catch (VendaInvalida $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            $action->halt();
        }

        Notification::make()->title($feito)->success()->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDespesas::route('/'),
            'create' => CreateDespesa::route('/nova'),
        ];
    }
}
