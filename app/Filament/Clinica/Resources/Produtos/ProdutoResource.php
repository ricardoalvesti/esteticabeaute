<?php

namespace App\Filament\Clinica\Resources\Produtos;

use App\Domain\Fichas\PermissoesFicha;
use App\Domain\Financeiro\Margem;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Produtos\Models\Marca;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Componentes\CampoDinheiro;
use App\Filament\Clinica\Componentes\CamposFiscais;
use App\Filament\Clinica\Resources\Produtos\Pages\CreateProduto;
use App\Filament\Clinica\Resources\Produtos\Pages\EditProduto;
use App\Filament\Clinica\Resources\Produtos\Pages\ListProdutos;
use App\Support\Dinheiro;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class ProdutoResource extends Resource
{
    protected static ?string $model = Produto::class;

    protected static ?string $slug = 'produtos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'produto';

    protected static ?string $pluralModelLabel = 'produtos';

    protected static ?string $navigationLabel = 'Produtos';

    public static function canAccess(): bool
    {
        return PermissoesFicha::aplica(auth()->user());
    }

    public static function campoConteudo(): TextInput
    {
        return TextInput::make('conteudo')->label('Quanto vem em cada frasco ou seringa')->numeric()->step('any')->minValue(0.01)->maxValue(9999999)
            ->suffix(fn (Get $get) => $get('unidade'))->placeholder('Ex.: 100')
            ->visible(fn (Get $get) => $get('unidade') !== 'un');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Produto')->icon(Heroicon::OutlinedCube)->columnSpanFull()->columns(['default' => 1, 'md' => 2])->schema([
                TextInput::make('descricao')->label('Descrição')->required()->maxLength(120)->autofocus()->placeholder('Ex.: Toxina botulínica 100 U'),
                Select::make('marca_id')->label('Marca')
                    ->options(fn (?Produto $record) => Marca::query()->where(fn ($query) => $query->where('ativo', true)->orWhere('id', $record?->marca_id))->orderBy('nome')->pluck('nome', 'id'))
                    ->searchable()
                    ->createOptionForm([MarcaResource::campoNome()])
                    ->createOptionUsing(fn (array $data) => Marca::create($data)->getKey()),
                ToggleButtons::make('unidade')->label('Unidade')->options(Produto::UNIDADES_CADASTRO)->inline()->default('U')->required()->live()
                    ->helperText('Use "un" para itens vendidos ao paciente, como um creme. Eles não aparecem nas fichas.'),
                self::campoConteudo(),
                ...CampoDinheiro::precoECusto(),
                TextInput::make('estoque_minimo')->label('Avisar quando o estoque chegar a')->numeric()->step('any')->minValue(0)->maxValue(9999999)
                    ->suffix(fn (Get $get) => $get('unidade'))
                    ->visible(fn () => PermissoesFinanceiro::consultaEstoque(auth()->user())),
                Toggle::make('ativo')->label('Ativo (aparece nas sugestões)')->default(true)->inline(false),
            ]),
            CamposFiscais::produto(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('marca'))
            ->columns([
                TextColumn::make('descricao')->label('Produto')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('marca.nome')->label('Marca')->searchable()->placeholder('—'),
                TextColumn::make('unidade')->label('Unidade')->badge(),
                TextColumn::make('preco')->label('Preço')->money('BRL')->placeholder('—')->sortable(),
                TextColumn::make('margem')->label('Margem')->placeholder('—')
                    ->state(fn (Produto $record) => $record->preco === null || $record->custo === null ? null : Margem::texto(Margem::entre(Dinheiro::doBanco($record->preco), Dinheiro::doBanco($record->custo))))
                    ->visible(fn () => PermissoesFinanceiro::administra(auth()->user())),
                IconColumn::make('ativo')->label('Ativo')->boolean(),
            ])
            ->filters([SelectFilter::make('unidade')->label('Unidade')->options(Produto::UNIDADES_CADASTRO)])
            ->defaultSort('descricao')
            ->recordUrl(fn (Produto $record) => static::getUrl('edit', ['record' => $record]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()])
            ->emptyStateHeading('Nenhum produto ainda')
            ->emptyStateDescription('Cadastre os produtos para escolhê-los nos modelos e nas fichas.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProdutos::route('/'),
            'create' => CreateProduto::route('/novo'),
            'edit' => EditProduto::route('/{record}/editar'),
        ];
    }
}
