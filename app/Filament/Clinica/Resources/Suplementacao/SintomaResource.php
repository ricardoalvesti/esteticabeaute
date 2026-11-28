<?php

namespace App\Filament\Clinica\Resources\Suplementacao;

use App\Domain\Contas\ContaAtual;
use App\Domain\Suplementacao\Models\Sintoma;
use App\Filament\Clinica\Resources\Suplementacao\Pages\CreateSintoma;
use App\Filament\Clinica\Resources\Suplementacao\Pages\EditSintoma;
use App\Filament\Clinica\Resources\Suplementacao\Pages\ListSintomas;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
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

class SintomaResource extends Resource
{
    protected static ?string $model = Sintoma::class;

    protected static ?string $slug = 'sintomas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'sintoma';

    protected static ?string $pluralModelLabel = 'sintomas';

    protected static ?string $navigationLabel = 'Sintomas';

    protected static ?string $recordTitleAttribute = 'nome';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Sintoma')
                ->icon(Heroicon::OutlinedHeart)->columnSpanFull()
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('nome')->label('Sintoma ou queixa')->required()->maxLength(120)->autofocus()
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('conta_id', app(ContaAtual::class)->id())),
                    TextInput::make('categoria')->label('Categoria')->maxLength(60)->placeholder('Ex.: Pele, Energia, Cabelo e unhas'),
                    Toggle::make('ativo')->label('Ativo')->default(true),
                    CheckboxList::make('suplementos')
                        ->label('Suplementos que costumam ser sugeridos para este sintoma')
                        ->relationship('suplementos', 'nome', fn ($query) => $query->where('ativo', true)->orderBy('nome'))
                        ->columns(['default' => 1, 'md' => 3])
                        ->searchable()
                        ->helperText('Na indicação, estes suplementos aparecem como sugestão. A decisão final é sempre do profissional.')
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')->label('Sintoma')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('categoria')->label('Categoria')->badge()->color('gray')->placeholder('—')->sortable(),
                TextColumn::make('suplementos.nome')->label('Sugere')->badge()->limitList(3)->expandableLimitedList()->visibleFrom('lg'),
                IconColumn::make('ativo')->label('Ativo')->boolean(),
            ])
            ->defaultSort('nome')
            ->recordUrl(fn (Sintoma $r) => static::getUrl('edit', ['record' => $r]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSintomas::route('/'),
            'create' => CreateSintoma::route('/novo'),
            'edit' => EditSintoma::route('/{record}/editar'),
        ];
    }
}
