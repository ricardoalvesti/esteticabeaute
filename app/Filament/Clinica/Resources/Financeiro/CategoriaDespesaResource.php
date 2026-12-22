<?php

namespace App\Filament\Clinica\Resources\Financeiro;

use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Models\CategoriaDespesa;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreateCategoriaDespesa;
use App\Filament\Clinica\Resources\Financeiro\Pages\EditCategoriaDespesa;
use App\Filament\Clinica\Resources\Financeiro\Pages\ListCategoriasDespesa;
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

class CategoriaDespesaResource extends Resource
{
    protected static ?string $model = CategoriaDespesa::class;

    protected static ?string $slug = 'categorias-de-despesa';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 9;

    protected static ?string $modelLabel = 'categoria de despesa';

    protected static ?string $pluralModelLabel = 'categorias de despesa';

    protected static ?string $navigationLabel = 'Categorias de despesa';

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::administra(auth()->user());
    }

    public static function campoNome(): TextInput
    {
        return TextInput::make('nome')->label('Nome')->required()->maxLength(80)->autofocus()
            ->unique(table: CategoriaDespesa::class, ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('conta_id', app(ContaAtual::class)->id()));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Categoria')->icon(Heroicon::OutlinedTag)->columnSpanFull()->columns(['default' => 1, 'md' => 2])->schema([
                self::campoNome(),
                Toggle::make('ativo')->label('Ativa (aparece ao lançar)')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')->label('Categoria')->searchable()->weight('semibold'),
                IconColumn::make('ativo')->label('Ativa')->boolean(),
            ])
            ->defaultSort('ordem')
            ->recordUrl(fn (CategoriaDespesa $record) => static::getUrl('edit', ['record' => $record]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategoriasDespesa::route('/'),
            'create' => CreateCategoriaDespesa::route('/nova'),
            'edit' => EditCategoriaDespesa::route('/{record}/editar'),
        ];
    }
}
