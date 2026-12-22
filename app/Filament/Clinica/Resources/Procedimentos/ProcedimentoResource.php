<?php

namespace App\Filament\Clinica\Resources\Procedimentos;

use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Componentes\CampoDinheiro;
use App\Filament\Clinica\Componentes\CamposFiscais;
use App\Filament\Clinica\Resources\Procedimentos\Pages\CreateProcedimento;
use App\Filament\Clinica\Resources\Procedimentos\Pages\EditProcedimento;
use App\Filament\Clinica\Resources\Procedimentos\Pages\ListProcedimentos;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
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

class ProcedimentoResource extends Resource
{
    protected static ?string $model = Procedimento::class;

    protected static ?string $slug = 'procedimentos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'procedimento';

    protected static ?string $pluralModelLabel = 'procedimentos';

    protected static ?string $recordTitleAttribute = 'nome';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Procedimento')
                ->icon(Heroicon::OutlinedSparkles)
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('nome')
                        ->label('Nome')
                        ->required()
                        ->maxLength(120)
                        ->autofocus()
                        ->columnSpanFull()
                        ->unique(
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule) => $rule->where('conta_id', app(ContaAtual::class)->id()),
                        ),
                    TextInput::make('duracao_minutos')
                        ->label('Duração (minutos)')
                        ->numeric()->minValue(5)->maxValue(600)->default(60)->required(),
                    TextInput::make('intervalo_manutencao_meses')
                        ->label('Manutenção a cada (meses)')
                        ->numeric()->minValue(1)->maxValue(60)
                        ->helperText('Ao realizar o atendimento, o sistema calcula a data do retorno. Deixe vazio se não há manutenção.'),
                    Select::make('ficha_modelo_id')
                        ->label('Ficha de anamnese')
                        ->options(fn () => FichaModelo::query()->where('ativo', true)->orderBy('nome')->pluck('nome', 'id'))
                        ->native(false)
                        ->helperText('Sugerida ao criar a ficha a partir do atendimento.'),
                    ...CampoDinheiro::precoECusto(),
                    Toggle::make('ativo')->label('Ativo')->default(true),
                ]),
            CamposFiscais::servico(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')->label('Procedimento')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('duracao_minutos')->label('Duração')->suffix(' min'),
                TextColumn::make('intervalo_manutencao_meses')->label('Manutenção')
                    ->formatStateUsing(fn ($state) => $state ? "a cada {$state} ".($state == 1 ? 'mês' : 'meses') : '—'),
                TextColumn::make('preco')->label('Preço')->money('BRL')->placeholder('—')->sortable(),
                IconColumn::make('ativo')->label('Ativo')->boolean(),
            ])
            ->defaultSort('nome')
            ->recordUrl(fn (Procedimento $r) => static::getUrl('edit', ['record' => $r]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProcedimentos::route('/'),
            'create' => CreateProcedimento::route('/novo'),
            'edit' => EditProcedimento::route('/{record}/editar'),
        ];
    }
}
