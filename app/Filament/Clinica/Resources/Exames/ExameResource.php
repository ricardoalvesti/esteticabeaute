<?php

namespace App\Filament\Clinica\Resources\Exames;

use App\Domain\Contas\ContaAtual;
use App\Domain\Exames\Models\Exame;
use App\Filament\Clinica\Componentes\CampoDinheiro;
use App\Filament\Clinica\Componentes\CamposFiscais;
use App\Filament\Clinica\Resources\Exames\Pages\CreateExame;
use App\Filament\Clinica\Resources\Exames\Pages\EditExame;
use App\Filament\Clinica\Resources\Exames\Pages\ListExames;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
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

class ExameResource extends Resource
{
    protected static ?string $model = Exame::class;

    protected static ?string $slug = 'exames';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'exame';

    protected static ?string $pluralModelLabel = 'catálogo de exames';

    protected static ?string $navigationLabel = 'Exames (catálogo)';

    protected static ?string $recordTitleAttribute = 'nome';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Exame')
                ->icon(Heroicon::OutlinedBeaker)
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('nome')
                        ->label('Nome do exame')
                        ->required()->maxLength(120)->autofocus()->columnSpanFull()
                        ->unique(
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule) => $rule->where('conta_id', app(ContaAtual::class)->id()),
                        ),
                    TextInput::make('categoria')->label('Categoria')->maxLength(60)->placeholder('Ex.: Sangue, Vitaminas, Hormônios'),
                    Toggle::make('ativo')->label('Ativo')->default(true),
                    ...CampoDinheiro::precoECusto(),
                    Textarea::make('preparo')->label('Preparo do paciente')->rows(2)->columnSpanFull()
                        ->helperText('Aparece na solicitação impressa. Ex.: jejum de 8 horas.'),
                ]),
            CamposFiscais::servico(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')->label('Exame')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('categoria')->label('Categoria')->badge()->color('gray')->placeholder('—')->sortable(),
                TextColumn::make('preparo')->label('Preparo')->limit(50)->placeholder('—')->toggleable(),
                TextColumn::make('preco')->label('Preço')->money('BRL')->placeholder('—')->sortable(),
                IconColumn::make('ativo')->label('Ativo')->boolean(),
            ])
            ->defaultSort('nome')
            ->recordUrl(fn (Exame $r) => static::getUrl('edit', ['record' => $r]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExames::route('/'),
            'create' => CreateExame::route('/novo'),
            'edit' => EditExame::route('/{record}/editar'),
        ];
    }
}
