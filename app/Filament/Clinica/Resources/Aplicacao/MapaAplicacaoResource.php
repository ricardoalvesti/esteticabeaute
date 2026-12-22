<?php

namespace App\Filament\Clinica\Resources\Aplicacao;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Aplicacao\ProdutoDaFicha;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Resources\Aplicacao\Pages\CreateMapaAplicacao;
use App\Filament\Clinica\Resources\Aplicacao\Pages\EditMapaAplicacao;
use App\Filament\Clinica\Resources\Aplicacao\Pages\ListMapasAplicacao;
use App\Filament\Clinica\Resources\Estoque\Acoes\EstoqueAviso;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use App\Models\User;
use App\Support\Fuso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Mapa de aplicação: onde e quantas unidades foram aplicadas, com produto, lote e diluição. */
class MapaAplicacaoResource extends Resource
{
    protected static ?string $model = MapaAplicacao::class;

    protected static ?string $slug = 'mapas-de-aplicacao';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Atendimento';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'mapa de aplicação';

    protected static ?string $pluralModelLabel = 'mapas de aplicação';

    protected static ?string $navigationLabel = 'Mapa de aplicação';

    /** Último mapa do paciente, base para "repetir". */
    public static function ultimoDoPaciente(?int $pacienteId): ?MapaAplicacao
    {
        // Só mapas avulsos: os de fichas não se repetem aqui.
        return $pacienteId ? MapaAplicacao::where('paciente_id', $pacienteId)->whereIn('unidade', ['U', 'mL'])->whereNull('ficha_id')->latest('aplicada_em')->latest('id')->first() : null;
    }

    private static function repetir(): ?MapaAplicacao
    {
        return request()->boolean('repetir') ? static::ultimoDoPaciente((int) request()->query('paciente')) : null;
    }

    private static function sexoDe(mixed $pacienteId): ?string
    {
        return $pacienteId ? Paciente::find((int) $pacienteId)?->sexo : null;
    }

    /** Rastreio copiado de um mapa anterior: lote e validade são do frasco novo, então voltam vazios. */
    private static function rastreioRepetido(): ?array
    {
        $r = static::repetir()?->rastreio;

        if (! $r) {
            return null;
        }

        $r['etiquetas'] = array_map(fn ($e) => ['produto' => $e['produto'] ?? '', 'lote' => '', 'validade' => ''], $r['etiquetas'] ?? []);
        unset($r['sessao']);

        return $r;
    }

    /** O que a ficha tem e o formulário ainda não: é isso que o botão preenche. */
    private static function daFicha(Get $get): array
    {
        $ficha = FichaResource::canAccess() ? ProdutoDaFicha::ultimo((int) $get('paciente_id'), $get('unidade') === 'mL' ? 'mL' : 'U') : null;

        if (! $ficha) {
            return [null, []];
        }

        $faltam = collect(['produto', 'lote', 'validade'])
            ->filter(fn ($campo) => blank($get($campo)) && filled($ficha[$campo]))
            ->mapWithKeys(fn ($campo) => [$campo => $ficha[$campo]])->all();

        return [$ficha['data'], $faltam];
    }

    private static function botaoDaFicha(): Actions
    {
        return Actions::make([
            Action::make('trazerDaFicha')
                ->label(fn (Get $get) => trim('Trazer da ficha de '.static::daFicha($get)[0]?->format('d/m/Y')))
                ->icon(Heroicon::OutlinedClipboardDocumentCheck)->color('gray')->size(Size::Large)
                ->visible(fn (Get $get) => static::daFicha($get)[1] !== [])
                ->action(function (Get $get, Set $set): void {
                    foreach (static::daFicha($get)[1] as $campo => $valor) {
                        $set($campo, $valor);
                    }

                    Notification::make()->title('Dados trazidos da ficha')->body('Confira com o frasco usado e salve o mapa.')->success()->send();
                }),
        ])->key('da-ficha')->columnSpanFull();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Paciente e aplicação')
                ->icon(Heroicon::OutlinedUser)->columnSpanFull()
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Select::make('paciente_id')
                        ->label('Paciente')
                        ->options(fn () => Paciente::query()->orderBy('nome')->pluck('nome', 'id'))
                        ->searchable()->required()
                        ->default(fn () => request()->query('paciente'))
                        ->live()
                        ->afterStateUpdated(function ($state, Set $set, ?MapaAplicacao $record): void {
                            if ($record === null && ($sexo = static::sexoDe($state))) {
                                $set('sexo', $sexo);
                            }
                        }),
                    DatePicker::make('aplicada_em')->label('Data')->native(false)->displayFormat('d/m/Y')->default(fn () => Fuso::hoje())->required(),
                    Select::make('profissional_id')
                        ->label('Profissional')
                        ->options(fn () => User::query()->where('conta_id', auth()->user()->conta_id)->where('ativo', true)->orderBy('name')->pluck('name', 'id'))
                        ->default(fn () => auth()->id())
                        ->searchable(),
                ]),
            Section::make('Produto e diluição')
                ->icon(Heroicon::OutlinedBeaker)->columnSpanFull()
                ->description(fn (Get $get) => $get('unidade') === 'mL' ? null : 'Informe como o frasco foi preparado. O sistema calcula a concentração e o volume.')
                ->columns(['default' => 2, 'md' => 5])
                ->schema([
                    static::botaoDaFicha(),
                    TextInput::make('produto')->label('Produto')->maxLength(120)->columnSpan(['default' => 2, 'md' => 2])
                        ->datalist(fn (Get $get) => Produto::sugestoes($get('unidade') ?: 'U'))
                        ->live(onBlur: true)->afterStateUpdated(EstoqueAviso::sugerirLote(fn (Get $get) => $get('unidade') ?: 'U'))
                        ->default(fn () => static::repetir()?->produto),
                    TextInput::make('lote')->label('Lote')->maxLength(60)->columnSpan(['default' => 1, 'md' => 1]),
                    DatePicker::make('validade')->label('Validade')->native(false)->displayFormat('d/m/Y')->columnSpan(['default' => 1, 'md' => 1]),
                    TextInput::make('frasco_unidades')->label('Unidades no frasco')->numeric()->minValue(1)->maxValue(10000)
                        ->live(onBlur: true)->columnSpan(['default' => 1, 'md' => 2])
                        ->visible(fn (Get $get) => $get('unidade') !== 'mL')
                        ->default(fn () => static::repetir()?->frasco_unidades),
                    TextInput::make('diluente_ml')->label('Diluente (mL)')->numeric()->minValue(0.1)->maxValue(100)
                        ->live(onBlur: true)->columnSpan(['default' => 1, 'md' => 2])
                        ->visible(fn (Get $get) => $get('unidade') !== 'mL')
                        ->default(fn () => static::repetir()?->diluente_ml),
                ]),
            Section::make('Mapa')
                ->icon(Heroicon::OutlinedMapPin)->columnSpanFull()
                ->schema([
                    Hidden::make('sexo')->default(fn () => static::sexoDe(request()->query('paciente')) ?? static::repetir()?->sexo ?? 'f'),
                    Hidden::make('unidade')->default(fn () => static::repetir()?->unidade ?? 'U'),
                    // Repetir um mapa antigo mantém o desenho antigo, para os pontos caírem no mesmo lugar.
                    Hidden::make('desenho')->default(fn () => static::repetir()?->desenho ?? 'foto'),
                    Hidden::make('rastreio')->default(fn () => static::rastreioRepetido()),
                    ViewField::make('pontos')->view('filament.forms.mapa-pontos')->hiddenLabel()
                        ->viewData(fn (?MapaAplicacao $record, Get $get) => [
                            'escolherSexo' => $record !== null || blank(static::sexoDe($get('paciente_id'))),
                            'desenho' => $record?->desenho ?? static::repetir()?->desenho ?? 'foto',
                            'conjunto' => $record?->conjunto_regioes ?? 'padrao',
                            'unidade' => $get('unidade') === 'mL' ? 'mL' : 'U',
                            'trocarUnidade' => true,
                        ])
                        ->default(fn () => static::repetir()?->pontos ?? []),
                    Textarea::make('observacoes')->label('Observações')->rows(2),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('aplicada_em')->label('Data')->date('d/m/Y')->sortable(),
                TextColumn::make('paciente.nome')->label('Paciente')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('produto')->label('Produto')->placeholder('—')->toggleable(),
                TextColumn::make('total_unidades')->label('Total')->badge()->color('primary')
                    ->formatStateUsing(fn (MapaAplicacao $record) => $record->totalFormatado()),
                TextColumn::make('lote')->label('Lote')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('aplicada_em', 'desc')
            ->recordUrl(null)
            ->emptyStateHeading('Nenhum mapa ainda')
            ->emptyStateDescription('Escolha o paciente e toque no rosto para marcar os pontos.')
            ->recordActions([
                Action::make('pdf')
                    ->label('PDF')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('primary')
                    ->url(fn (MapaAplicacao $r) => route('mapas-aplicacao.pdf', $r), shouldOpenInNewTab: true),
                Action::make('ficha')->label('Ficha')->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->visible(fn (MapaAplicacao $r) => $r->ficha_id !== null && FichaResource::canAccess())
                    ->url(fn (MapaAplicacao $r) => FichaResource::getUrl('view', ['record' => $r->ficha_id])),
                ActionGroup::make([
                    Action::make('repetir')
                        ->label('Repetir este mapa')
                        ->icon(Heroicon::OutlinedDocumentDuplicate)
                        ->url(fn (MapaAplicacao $r) => static::getUrl('create', ['paciente' => $r->paciente_id, 'repetir' => 1])),
                    EditAction::make()->label('Editar'),
                ])->visible(fn (MapaAplicacao $r) => $r->ficha_id === null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMapasAplicacao::route('/'),
            'create' => CreateMapaAplicacao::route('/novo'),
            'edit' => EditMapaAplicacao::route('/{record}/editar'),
        ];
    }
}
