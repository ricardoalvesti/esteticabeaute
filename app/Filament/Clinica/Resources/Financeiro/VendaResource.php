<?php

namespace App\Filament\Clinica\Resources\Financeiro;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Financeiro\CondicaoPagamento;
use App\Domain\Financeiro\Margem;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Financeiro\Models\VendaItem;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Financeiro\TipoItem;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Planos\LimitesDoPlano;
use App\Filament\Clinica\Componentes\CampoDinheiro;
use App\Filament\Clinica\Componentes\CampoForma;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreateVenda;
use App\Filament\Clinica\Resources\Financeiro\Pages\ListVendas;
use App\Filament\Clinica\Resources\Financeiro\Pages\ViewVenda;
use App\Filament\Clinica\Resources\Fiscal\NotaFiscalResource;
use App\Models\User;
use App\Support\Dinheiro;
use App\Support\Fuso;
use App\Support\Mascaras;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\TextSize;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class VendaResource extends Resource
{
    protected static ?string $model = Venda::class;

    protected static ?string $slug = 'vendas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'venda';

    protected static ?string $pluralModelLabel = 'vendas';

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::vende(auth()->user());
    }

    public static function urlCobrar(Atendimento $atendimento): string
    {
        return static::getUrl('create', ['atendimento' => $atendimento->id]);
    }

    public static function form(Schema $schema): Schema
    {
        $depois = fn (Get $get) => self::condicao($get) !== CondicaoPagamento::Agora;

        return $schema->columns(1)->components([
            Section::make('O que cobrar')->icon(Heroicon::OutlinedShoppingBag)->schema([
                Select::make('paciente_id')->label('Paciente')->required()->searchable()
                    ->default(fn (CreateVenda $livewire) => $livewire->pacienteInicial)
                    ->disabled(fn (CreateVenda $livewire) => $livewire->atendimentoId !== null)->dehydrated()
                    ->options(fn () => Paciente::query()->orderBy('nome')->limit(50)->pluck('nome', 'id'))
                    ->getSearchResultsUsing(fn (string $search) => Paciente::query()->where('nome', 'ilike', "%{$search}%")->orderBy('nome')->limit(50)->pluck('nome', 'id'))
                    ->getOptionLabelUsing(fn ($value) => Paciente::withTrashed()->find($value)?->nome)
                    ->createOptionForm([
                        TextInput::make('nome')->label('Nome completo')->required()->maxLength(150),
                        TextInput::make('telefone')->label('WhatsApp')->tel()->mask(Mascaras::telefone()),
                    ])
                    ->createOptionUsing(function (array $data) {
                        $conta = auth()->user()->conta->loadMissing('plano');

                        if (LimitesDoPlano::pacientesEsgotado($conta)) {
                            Notification::make()->title('Limite de pacientes do plano atingido')->body(LimitesDoPlano::mensagemPacientes($conta))->danger()->persistent()->send();

                            throw new Halt;
                        }

                        return Paciente::create($data)->getKey();
                    }),
                Repeater::make('itens')->label('Itens')->addActionLabel('Adicionar item')->minItems(1)->reorderable(false)
                    ->default(fn (CreateVenda $livewire) => [$livewire->itemInicial()])
                    ->columns(['default' => 3, 'lg' => 12])
                    ->schema([
                        Select::make('tipo')->label('Tipo')->options(TipoItem::class)->default(TipoItem::Procedimento)->native(false)->required()->selectablePlaceholder(false)
                            ->live()->afterStateUpdated(function (Set $set) {
                                $set('cadastro_id', null);
                                $set('preco', null);
                            })
                            ->columnSpan(['default' => 3, 'lg' => 3]),
                        Select::make('cadastro_id')->label('Item')->required()->searchable()
                            ->options(fn (Get $get, CreateVenda $livewire) => self::tipo($get)->opcoes(self::tipo($get) === TipoItem::Procedimento ? $livewire->itemInicial()['cadastro_id'] : null))
                            ->live()->afterStateUpdated(function ($state, Get $get, Set $set) {
                                $preco = $state ? self::tipo($get)->modelo()::find($state)?->preco : null;
                                $set('preco', $preco === null ? null : Dinheiro::paraCampo(Dinheiro::doBanco($preco)));
                            })
                            ->columnSpan(['default' => 3, 'lg' => 4]),
                        TextInput::make('quantidade')->label('Qtd.')->integer()->default(1)->minValue(1)->maxValue(999)->required()
                            ->live(onBlur: true)->columnSpan(['default' => 1, 'lg' => 2]),
                        CampoDinheiro::make('preco')->label('Preço')->required()->live(onBlur: true)
                            ->columnSpan(['default' => 2, 'lg' => 3]),
                        Select::make('profissional_id')->label('Profissional')->searchable()
                            ->options(fn (CreateVenda $livewire) => User::query()->where('conta_id', auth()->user()->conta_id)
                                ->where(fn ($query) => $query->where('ativo', true)->orWhere('id', $livewire->itemInicial()['profissional_id']))->orderBy('name')->pluck('name', 'id'))
                            ->columnSpan(['default' => 3, 'lg' => 7]),
                    ]),
            ]),
            Section::make('Pagamento')->icon(Heroicon::OutlinedBanknotes)->columns(['default' => 1, 'md' => 2])->schema([
                CampoDinheiro::make('desconto')->label('Desconto')->live(onBlur: true),
                TextEntry::make('total_a_cobrar')->label('Total')->size(TextSize::Large)->weight(FontWeight::Bold)
                    ->state(fn (Get $get) => Dinheiro::formatar(max(0, self::total($get)))),
                ToggleButtons::make('condicao')->label('Pagamento')->options(CondicaoPagamento::class)->default(CondicaoPagamento::Agora)
                    ->inline()->required()->live()->columnSpanFull(),
                CampoForma::make()->columnSpanFull()
                    ->visible(fn (Get $get) => self::condicao($get) !== CondicaoPagamento::Depois)
                    ->required(fn (Get $get) => self::total($get) !== 0)
                    ->helperText('Cartão parcelado conta como recebido: quem espera as parcelas é a clínica, pela maquininha.'),
                CampoDinheiro::make('sinal')->label('Valor do sinal')->required()
                    ->visible(fn (Get $get) => self::condicao($get) === CondicaoPagamento::Sinal),
                TextInput::make('vezes')->label('Dividir o restante em')->suffix('vezes')->integer()->default(1)->required()
                    ->minValue(1)->maxValue(VendaFluxo::MAX_PARCELAS)->visible($depois),
                DatePicker::make('primeiro_vencimento')->label('Primeiro vencimento')->native(false)->displayFormat('d/m/Y')->required()
                    ->default(fn () => Fuso::hoje()->addMonthNoOverflow())->visible($depois),
            ]),
            Section::make('Mais opções')->collapsed()->columns(['default' => 1, 'md' => 2])->schema([
                DatePicker::make('data')->label('Data da venda')->native(false)->displayFormat('d/m/Y')->required()
                    ->default(fn () => Fuso::hoje())->maxDate(fn () => Fuso::hoje()),
                Textarea::make('observacoes')->label('Observações')->rows(2)->maxLength(1000),
            ]),
        ]);
    }

    private static function tipo(Get $get): TipoItem
    {
        $tipo = $get('tipo');

        return $tipo instanceof TipoItem ? $tipo : (TipoItem::tryFrom((string) $tipo) ?? TipoItem::Procedimento);
    }

    private static function condicao(Get $get): CondicaoPagamento
    {
        $condicao = $get('condicao');

        return $condicao instanceof CondicaoPagamento ? $condicao : (CondicaoPagamento::tryFrom((string) $condicao) ?? CondicaoPagamento::Agora);
    }

    /** Total em centavos com o que está digitado agora. */
    private static function total(Get $get): int
    {
        return collect($get('itens') ?? [])->sum(fn (array $i) => Dinheiro::doCampo($i['preco'] ?? null) * (int) ($i['quantidade'] ?? 0))
            - Dinheiro::doCampo($get('desconto'));
    }

    public static function infolist(Schema $schema): Schema
    {
        $admin = fn () => PermissoesFinanceiro::administra(auth()->user());

        return $schema->columns(1)->components([
            Section::make('Resumo')->icon(Heroicon::OutlinedShoppingBag)->columns(['default' => 2, 'lg' => 4])->schema([
                TextEntry::make('paciente.nome')->label('Paciente')->weight(FontWeight::SemiBold),
                TextEntry::make('data')->label('Data')->date('d/m/Y'),
                TextEntry::make('total')->label('Total')->money('BRL')->weight(FontWeight::Bold),
                TextEntry::make('situacao')->label('Situação')->badge()->state(fn (Venda $record) => $record->situacao()[0])->color(fn (Venda $record) => $record->situacao()[1]),
                TextEntry::make('margem')->label('Margem')->visible(fn (Venda $record) => $admin() && $record->cancelada_em === null)
                    ->state(function (Venda $record) {
                        $m = Margem::da($record);

                        return $m['margem'] === null ? 'Falta o custo de '.implode(', ', $m['faltam']) : Margem::texto($m);
                    })
                    ->helperText(function (Venda $record) {
                        $m = Margem::da($record);

                        return $m['custo'] === null ? null : 'Custo '.Dinheiro::formatar($m['custo']).($m['taxas'] ? ' · taxas '.Dinheiro::formatar($m['taxas']) : '');
                    }),
                TextEntry::make('notas')->label('Notas fiscais')->columnSpanFull()
                    ->url(fn () => NotaFiscalResource::getUrl())
                    ->state(fn (Venda $record) => NotaFiscal::query()->where('venda_id', $record->id)->orderBy('id')->get()
                        ->map(fn (NotaFiscal $n) => $n->tipo->sigla().' '.$n->numero.' · '.$n->situacao->getLabel())->all())
                    ->listWithLineBreaks()
                    ->visible(fn (Venda $record) => NotaFiscal::query()->where('venda_id', $record->id)->exists()),
                TextEntry::make('desconto')->label('Desconto')->money('BRL')->visible(fn (Venda $record) => Dinheiro::doBanco($record->desconto) > 0),
                TextEntry::make('autor.name')->label('Registrada por')->placeholder('—'),
                TextEntry::make('observacoes')->label('Observações')->visible(fn (Venda $record) => filled($record->observacoes))->columnSpanFull(),
                TextEntry::make('cancelamento')->label('Cancelamento')->columnSpanFull()->visible(fn (Venda $record) => $record->cancelada_em !== null)
                    ->state(fn (Venda $record) => Fuso::local($record->cancelada_em)?->format('d/m/Y H:i').' · '.($record->canceladaPor?->name ?? '—').' · '.$record->motivo_cancelamento),
            ]),
            RepeatableEntry::make('itens')->label('Itens')->columns(['default' => 2, 'lg' => 6])->schema([
                TextEntry::make('descricao')->label('Item')->weight(FontWeight::SemiBold)->columnSpan(2),
                TextEntry::make('quantidade')->label('Quantidade'),
                TextEntry::make('preco_unitario')->label('Preço')->money('BRL'),
                TextEntry::make('total')->label('Total')->money('BRL'),
                TextEntry::make('custo_unitario')->label('Custo')->money('BRL')->placeholder('—')->visible($admin),
                TextEntry::make('profissional.name')->label('Profissional')->placeholder('—'),
                TextEntry::make('fornecedor')->label('Fornecedor')->state(fn (VendaItem $record) => $record->fornecedores())
                    ->visible(fn (VendaItem $record) => $admin() && $record->tipo === TipoItem::Produto && $record->fornecedores() !== ''),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['paciente', 'parcelas', 'itens']))
            ->columns(self::colunas())
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Venda $record) => static::getUrl('view', ['record' => $record]))
            ->emptyStateHeading('Nenhuma venda aqui')
            ->emptyStateDescription('Toque em "Cobrar" num atendimento realizado ou em "Nova venda".');
    }

    /** @return list<TextColumn> usadas também na aba do paciente (lá, sem a coluna do nome) */
    public static function colunas(bool $comPaciente = true): array
    {
        return array_values(array_filter([
            TextColumn::make('numero')->label('Nº')->sortable(),
            TextColumn::make('data')->label('Data')->date('d/m/Y')->sortable(),
            $comPaciente ? TextColumn::make('paciente.nome')->label('Paciente')->searchable()->weight('semibold') : null,
            TextColumn::make('resumo')->label('Itens')->state(fn (Venda $record) => $record->itens->pluck('descricao')->join(', '))->limit(50)->toggleable(),
            TextColumn::make('total')->label('Total')->money('BRL')->sortable(),
            TextColumn::make('situacao')->label('Situação')->badge()->state(fn (Venda $record) => $record->situacao()[0])->color(fn (Venda $record) => $record->situacao()[1]),
        ]));
    }

    public static function getRelations(): array
    {
        return [RelationManagers\ParcelasRelationManager::class, RelationManagers\RecebimentosRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVendas::route('/'),
            'create' => CreateVenda::route('/nova'),
            'view' => ViewVenda::route('/{record}'),
        ];
    }
}
