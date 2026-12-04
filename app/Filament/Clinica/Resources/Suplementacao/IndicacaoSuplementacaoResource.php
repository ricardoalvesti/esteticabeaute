<?php

namespace App\Filament\Clinica\Resources\Suplementacao;

use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Suplementacao\AlertaDeInteracoes;
use App\Domain\Suplementacao\Models\IndicacaoSuplementacao;
use App\Support\Fuso;
use Filament\Schemas\Components\Callout;
use App\Domain\Suplementacao\Models\Sintoma;
use App\Domain\Suplementacao\Models\Suplemento;
use App\Filament\Clinica\Resources\Exames\SolicitacaoExameResource;
use App\Filament\Clinica\Resources\Suplementacao\Pages\CreateIndicacaoSuplementacao;
use App\Filament\Clinica\Resources\Suplementacao\Pages\EditIndicacaoSuplementacao;
use App\Filament\Clinica\Resources\Suplementacao\Pages\ListIndicacoesSuplementacao;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Indicação de suplementação: sintomas do paciente, suplementos sugeridos pela clínica e a decisão do profissional. */
class IndicacaoSuplementacaoResource extends Resource
{
    protected static ?string $model = IndicacaoSuplementacao::class;

    protected static ?string $slug = 'suplementacao';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Atendimento';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'indicação de suplementação';

    protected static ?string $pluralModelLabel = 'suplementação';

    protected static ?string $navigationLabel = 'Suplementação';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Paciente e sintomas')
                ->icon(Heroicon::OutlinedHeart)->columnSpanFull()
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    Select::make('paciente_id')
                        ->label('Paciente')
                        ->options(fn () => Paciente::query()->orderBy('nome')->pluck('nome', 'id'))
                        ->searchable()->required()->live()
                        ->default(fn () => request()->query('paciente')),
                    DatePicker::make('indicada_em')->label('Data')->native(false)->displayFormat('d/m/Y')->default(fn () => Fuso::hoje())->required(),
                    CheckboxList::make('sintomas')
                        ->label('Sintomas e queixas')
                        ->relationship('sintomas', 'nome', fn ($query) => $query->where('ativo', true)->orderBy('categoria')->orderBy('nome'))
                        ->searchable()
                        ->columns(['default' => 1, 'md' => 3])
                        ->live()
                        ->noSearchResultsMessage('Nenhum sintoma encontrado.')
                        ->helperText('Ao marcar, os suplementos sugeridos pela clínica entram na lista abaixo. Cadastre sintomas em Cadastros → Sintomas.')
                        ->afterStateUpdated(function (?array $state, Get $get, Set $set): void {
                            $atuais = $get('itens') ?? [];
                            $jaTem = collect($atuais)->pluck('suplemento_id')->filter()->all();

                            foreach (IndicacaoSuplementacao::sugestoesPara($state ?? []) as $id) {
                                if (! in_array($id, $jaTem, true)) {
                                    $atuais[(string) str()->uuid()] = ['suplemento_id' => $id, 'posologia' => null, 'duracao' => null];
                                }
                            }

                            $set('itens', $atuais);
                        })
                        ->columnSpanFull(),
                ]),
            Section::make('Suplementos indicados')
                ->icon(Heroicon::OutlinedSparkles)->columnSpanFull()
                ->description('Confira, ajuste e preencha a posologia. A decisão final é do profissional responsável.')
                ->schema([
                    Callout::make('Atenção: possível interação')
                        ->warning()
                        ->description(fn (Get $get) => AlertaDeInteracoes::descrever(self::alertasDoForm($get)))
                        ->visible(fn (Get $get) => self::alertasDoForm($get) !== []),
                    Repeater::make('itens')
                        ->live()
                        ->relationship()
                        ->label('')
                        ->addActionLabel('Adicionar suplemento')
                        ->defaultItems(0)
                        ->columns(['default' => 1, 'md' => 3])
                        ->schema([
                            Select::make('suplemento_id')
                                ->label('Suplemento')
                                ->options(fn () => Suplemento::query()->where('ativo', true)->orderBy('nome')->pluck('nome', 'id'))
                                ->searchable()->required()->distinct(),
                            TextInput::make('posologia')->label('Posologia')->maxLength(160)->placeholder('Ex.: 1 cápsula ao dia'),
                            TextInput::make('duracao')->label('Duração')->maxLength(80)->placeholder('Ex.: 60 dias'),
                        ]),
                    Textarea::make('observacoes')->label('Observações para o paciente')->rows(2),
                    Select::make('profissional_id')
                        ->label('Profissional responsável')
                        ->options(fn () => User::query()->where('conta_id', auth()->user()->conta_id)->where('ativo', true)->orderBy('name')->pluck('name', 'id'))
                        ->default(fn () => auth()->id())
                        ->searchable(),
                ]),
        ]);
    }

    private static function alertasDoForm(Get $get): array
    {
        $ids = collect($get('itens') ?? [])->pluck('suplemento_id')->filter()->all();

        return AlertaDeInteracoes::para((int) $get('paciente_id') ?: null, $ids);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('indicada_em')->label('Data')->date('d/m/Y')->sortable(),
                TextColumn::make('paciente.nome')->label('Paciente')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('sintomas.nome')->label('Sintomas')->badge()->color('gray')->limitList(3)->expandableLimitedList()->visibleFrom('xl'),
                TextColumn::make('itens_count')->label('Suplementos')->counts('itens')->badge()->color('primary'),
            ])
            ->defaultSort('indicada_em', 'desc')
            ->recordUrl(null)
            ->emptyStateHeading('Nenhuma indicação ainda')
            ->emptyStateDescription('Escolha o paciente, marque os sintomas e confira os suplementos sugeridos.')
            ->recordActions([
                Action::make('pdf')
                    ->label('PDF')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('primary')
                    ->url(fn (IndicacaoSuplementacao $r) => route('suplementacao.pdf', $r), shouldOpenInNewTab: true),
                ActionGroup::make([
                    Action::make('exames')
                        ->label('Solicitar exames')
                        ->icon(Heroicon::OutlinedClipboardDocumentList)
                        ->url(fn (IndicacaoSuplementacao $r) => SolicitacaoExameResource::getUrl('create', ['paciente' => $r->paciente_id])),
                    EditAction::make()->label('Editar'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListIndicacoesSuplementacao::route('/'),
            'create' => CreateIndicacaoSuplementacao::route('/novo'),
            'edit' => EditIndicacaoSuplementacao::route('/{record}/editar'),
        ];
    }
}
