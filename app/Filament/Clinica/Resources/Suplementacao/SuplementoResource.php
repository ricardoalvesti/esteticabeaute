<?php

namespace App\Filament\Clinica\Resources\Suplementacao;

use App\Domain\Contas\ContaAtual;
use App\Domain\Suplementacao\Models\Suplemento;
use App\Filament\Clinica\Resources\Suplementacao\Pages\CreateSuplemento;
use App\Filament\Clinica\Resources\Suplementacao\Pages\EditSuplemento;
use App\Filament\Clinica\Resources\Suplementacao\Pages\ListSuplementos;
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

class SuplementoResource extends Resource
{
    protected static ?string $model = Suplemento::class;

    protected static ?string $slug = 'suplementos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'suplemento';

    protected static ?string $pluralModelLabel = 'suplementos e vitaminas';

    protected static ?string $navigationLabel = 'Suplementos e vitaminas';

    protected static ?string $recordTitleAttribute = 'nome';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Suplemento ou vitamina')
                ->icon(Heroicon::OutlinedBeaker)
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('nome')->label('Nome')->required()->maxLength(120)->autofocus()
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('conta_id', app(ContaAtual::class)->id())),
                    TextInput::make('apresentacao')->label('Apresentação')->maxLength(80)->placeholder('Ex.: cápsula, sachê, ampola'),
                    Textarea::make('orientacoes')->label('Orientações gerais')->rows(2)->columnSpanFull()
                        ->helperText('Aparecem no documento do paciente. Ex.: tomar junto a uma refeição.'),
                    Textarea::make('termos_alerta')->label('Palavras de atenção')->rows(2)->columnSpanFull()
                        ->placeholder('Ex.: varfarina, anticoagulante')
                        ->helperText('Se alguma dessas palavras aparecer nas alergias ou nos medicamentos do paciente, o sistema avisa ao indicar este suplemento. Separe por vírgula.'),
                    TextInput::make('aviso_alerta')->label('Recado do alerta')->maxLength(300)->columnSpanFull()
                        ->placeholder('Ex.: avaliar antes de indicar'),
                    Toggle::make('ativo')->label('Ativo')->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')->label('Suplemento')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('apresentacao')->label('Apresentação')->placeholder('—'),
                TextColumn::make('orientacoes')->label('Orientações')->limit(50)->placeholder('—')->toggleable(),
                IconColumn::make('ativo')->label('Ativo')->boolean(),
            ])
            ->defaultSort('nome')
            ->recordUrl(fn (Suplemento $r) => static::getUrl('edit', ['record' => $r]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSuplementos::route('/'),
            'create' => CreateSuplemento::route('/novo'),
            'edit' => EditSuplemento::route('/{record}/editar'),
        ];
    }
}
