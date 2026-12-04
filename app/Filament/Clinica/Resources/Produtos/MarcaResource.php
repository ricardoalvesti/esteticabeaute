<?php

namespace App\Filament\Clinica\Resources\Produtos;

use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\PermissoesFicha;
use App\Domain\Produtos\Models\Marca;
use App\Filament\Clinica\Resources\Produtos\Pages\CreateMarca;
use App\Filament\Clinica\Resources\Produtos\Pages\EditMarca;
use App\Filament\Clinica\Resources\Produtos\Pages\ListMarcas;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class MarcaResource extends Resource
{
    protected static ?string $model = Marca::class;

    protected static ?string $slug = 'marcas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 7;

    protected static ?string $modelLabel = 'marca';

    protected static ?string $pluralModelLabel = 'marcas';

    protected static ?string $navigationLabel = 'Marcas';

    public static function canAccess(): bool
    {
        return PermissoesFicha::aplica(auth()->user());
    }

    /** Campo do nome, usado aqui e na criação rápida dentro do produto. */
    public static function campoNome(): TextInput
    {
        return TextInput::make('nome')->label('Nome da marca')->required()->maxLength(80)->autofocus()
            ->unique(table: 'marcas', ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('conta_id', app(ContaAtual::class)->id()));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Marca')->columnSpanFull()->columns(['default' => 1, 'md' => 2])->schema([
                static::campoNome(),
                Toggle::make('ativo')->label('Ativa')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')->label('Marca')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('produtos_count')->label('Produtos')->counts('produtos'),
                IconColumn::make('ativo')->label('Ativa')->boolean(),
            ])
            ->defaultSort('nome')
            ->recordUrl(fn (Marca $record) => static::getUrl('edit', ['record' => $record]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()])
            ->emptyStateHeading('Nenhuma marca ainda');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMarcas::route('/'),
            'create' => CreateMarca::route('/nova'),
            'edit' => EditMarca::route('/{record}/editar'),
        ];
    }
}
