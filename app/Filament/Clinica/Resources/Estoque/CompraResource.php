<?php

namespace App\Filament\Clinica\Resources\Estoque;

use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Estoque\Models\Compra;
use App\Domain\Estoque\Models\Fornecedor;
use App\Domain\Financeiro\DespesaFluxo;
use App\Domain\Financeiro\Models\Despesa;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Componentes\CampoDinheiro;
use App\Filament\Clinica\Componentes\CampoForma;
use App\Filament\Clinica\Resources\Estoque\Pages\CreateCompra;
use App\Filament\Clinica\Resources\Estoque\Pages\ListCompras;
use App\Filament\Clinica\Resources\Estoque\Pages\ViewCompra;
use App\Filament\Clinica\Resources\Produtos\ProdutoResource;
use App\Support\Dinheiro;
use App\Support\Fuso;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** O que a clínica pagou aos fornecedores. Não se edita: errou, cancela e lança de novo. */
class CompraResource extends Resource
{
    protected static ?string $model = Compra::class;

    protected static ?string $slug = 'compras';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'compra';

    protected static ?string $pluralModelLabel = 'compras';

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::administra(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Compra')->icon(Heroicon::OutlinedShoppingCart)->columns(['default' => 1, 'md' => 3])->schema([
                Select::make('fornecedor_id')->label('Fornecedor')->required()->searchable()
                    ->options(fn () => Fornecedor::query()->where('ativo', true)->orderBy('nome')->pluck('nome', 'id'))
                    ->createOptionForm([FornecedorResource::campoNome()])
                    ->createOptionUsing(fn (array $data) => Fornecedor::create($data)->getKey()),
                DatePicker::make('data')->label('Data')->native(false)->displayFormat('d/m/Y')->required()
                    ->default(fn () => Fuso::hoje())->maxDate(fn () => Fuso::hoje()),
                TextInput::make('nota_numero')->label('Nº da nota')->maxLength(60),
            ]),
            Section::make('Pagamento')->icon(Heroicon::OutlinedBanknotes)->columns(['default' => 1, 'md' => 2])->schema([
                ToggleButtons::make('pago')->label('Pagamento')->options([1 => 'Já paguei', 0 => 'A prazo'])->default(1)->inline()->required()->live()->columnSpanFull(),
                CampoForma::make()->required(false)->visible(fn (Get $get) => (bool) $get('pago'))->columnSpanFull(),
                TextInput::make('vezes')->label('Em quantas vezes')->suffix('vezes')->integer()->default(1)->required()
                    ->minValue(1)->maxValue(DespesaFluxo::MAX_VEZES)->visible(fn (Get $get) => ! $get('pago')),
                DatePicker::make('primeiro_vencimento')->label('Primeiro vencimento')->native(false)->displayFormat('d/m/Y')->required()
                    ->default(fn () => Fuso::hoje()->addMonthNoOverflow())->visible(fn (Get $get) => ! $get('pago')),
            ]),
            Section::make('Produtos')->icon(Heroicon::OutlinedCube)->schema([
                Repeater::make('itens')->hiddenLabel()->addActionLabel('Adicionar produto')->minItems(1)->defaultItems(1)->reorderable(false)
                    ->columns(['default' => 2, 'lg' => 12])
                    ->schema([
                        Select::make('produto_id')->label('Produto')->required()->searchable()
                            ->options(fn () => Produto::query()->with('marca')->where('ativo', true)->orderBy('descricao')->get()->mapWithKeys(fn (Produto $p) => [$p->id => $p->rotulo()]))
                            ->createOptionForm([
                                TextInput::make('descricao')->label('Descrição')->required()->maxLength(120),
                                ToggleButtons::make('unidade')->label('Unidade')->options(Produto::UNIDADES_CADASTRO)->inline()->default('U')->required()->live(),
                                ProdutoResource::campoConteudo(),
                            ])
                            ->createOptionUsing(fn (array $data) => Produto::create($data)->getKey())
                            ->live()->afterStateUpdated(function ($state, Set $set) {
                                $custo = $state ? Produto::find($state)?->custo : null;
                                $set('custo', $custo === null ? null : Dinheiro::paraCampo(Dinheiro::doBanco($custo)));
                            })
                            ->columnSpan(['default' => 2, 'lg' => 5]),
                        TextInput::make('quantidade')->label('Qtd.')->integer()->default(1)->minValue(1)->maxValue(9999)->required()
                            ->live(onBlur: true)->columnSpan(['default' => 1, 'lg' => 2]),
                        CampoDinheiro::make('custo')->label('Custo de cada um')->required()->live(onBlur: true)
                            ->columnSpan(['default' => 1, 'lg' => 5]),
                        // Só pergunta quando o estoque precisa e o cadastro ainda não diz.
                        ProdutoResource::campoConteudo()->required()->columnSpan(['default' => 2, 'lg' => 4])
                            ->suffix(fn (Get $get) => self::semConteudo($get)?->unidade)
                            ->visible(fn (Get $get) => self::semConteudo($get) !== null),
                        TextInput::make('lote')->label('Lote')->maxLength(60)->columnSpan(['default' => 1, 'lg' => 4]),
                        DatePicker::make('validade')->label('Validade')->native(false)->displayFormat('d/m/Y')->columnSpan(['default' => 1, 'lg' => 4]),
                    ]),
                TextEntry::make('total_da_compra')->label('Total')->size(TextSize::Large)->weight(FontWeight::Bold)
                    ->state(fn (Get $get) => Dinheiro::formatar(collect($get('itens') ?? [])->sum(fn (array $i) => Dinheiro::doCampo($i['custo'] ?? null) * (int) ($i['quantidade'] ?? 0)))),
                Textarea::make('observacoes')->label('Observações')->rows(2)->maxLength(1000),
            ]),
        ]);
    }

    private static function semConteudo(Get $get): ?Produto
    {
        $produto = $get('produto_id') ? Produto::find($get('produto_id')) : null;

        return $produto && $produto->faltaConteudo() && $produto->controla_estoque_desde && EstoqueFluxo::ligado() ? $produto : null;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Resumo')->icon(Heroicon::OutlinedShoppingCart)->columns(['default' => 2, 'lg' => 4])->schema([
                TextEntry::make('fornecedor.nome')->label('Fornecedor')->weight(FontWeight::SemiBold),
                TextEntry::make('data')->label('Data')->date('d/m/Y'),
                TextEntry::make('total')->label('Total')->money('BRL')->weight(FontWeight::Bold),
                TextEntry::make('nota_numero')->label('Nº da nota')->placeholder('—'),
                TextEntry::make('autor.name')->label('Registrada por')->placeholder('—'),
                TextEntry::make('observacoes')->label('Observações')->visible(fn (Compra $record) => filled($record->observacoes))->columnSpanFull(),
                TextEntry::make('cancelamento')->label('Cancelamento')->columnSpanFull()->visible(fn (Compra $record) => $record->cancelada_em !== null)
                    ->state(fn (Compra $record) => Fuso::local($record->cancelada_em)?->format('d/m/Y H:i').' · '.($record->canceladaPor?->name ?? '—').' · '.$record->motivo_cancelamento),
            ]),
            RepeatableEntry::make('itens')->label('Produtos')->columns(['default' => 2, 'lg' => 7])->schema([
                TextEntry::make('descricao')->label('Produto')->weight(FontWeight::SemiBold)->columnSpan(2),
                TextEntry::make('quantidade')->label('Quantidade'),
                TextEntry::make('custo_unitario')->label('Custo de cada um')->money('BRL'),
                TextEntry::make('total')->label('Total')->money('BRL'),
                TextEntry::make('lote')->label('Lote')->placeholder('—'),
                TextEntry::make('validade')->label('Validade')->date('d/m/Y')->placeholder('—'),
            ]),
            RepeatableEntry::make('despesas')->label('Contas')->columns(['default' => 2, 'lg' => 4])
                ->visible(fn (Compra $record) => $record->despesas->isNotEmpty())->schema([
                    TextEntry::make('vencimento')->label('Vencimento')->date('d/m/Y'),
                    TextEntry::make('valor')->label('Valor')->money('BRL'),
                    TextEntry::make('situacao')->label('Situação')->badge()->state(fn (Despesa $record) => $record->situacao()),
                    TextEntry::make('pago_em')->label('Pago em')->date('d/m/Y')->placeholder('—'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['fornecedor', 'itens']))
            ->columns([
                TextColumn::make('data')->label('Data')->date('d/m/Y')->sortable(),
                TextColumn::make('fornecedor.nome')->label('Fornecedor')->searchable()->weight('semibold'),
                TextColumn::make('resumo')->label('Produtos')->state(fn (Compra $record) => $record->itens->pluck('descricao')->join(', '))->limit(50)->toggleable(),
                TextColumn::make('nota_numero')->label('Nº da nota')->searchable()->placeholder('—')->toggleable(),
                TextColumn::make('total')->label('Total')->money('BRL')->sortable(),
            ])
            ->defaultSort(fn ($query) => $query->orderByDesc('data')->orderByDesc('id'))
            ->recordUrl(fn (Compra $record) => static::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Nenhuma compra aqui')
            ->emptyStateDescription('Lance a compra para guardar o custo de cada produto e o fornecedor.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompras::route('/'),
            'create' => CreateCompra::route('/nova'),
            'view' => ViewCompra::route('/{record}'),
        ];
    }
}
