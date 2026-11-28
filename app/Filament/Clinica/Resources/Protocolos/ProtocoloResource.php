<?php

namespace App\Filament\Clinica\Resources\Protocolos;

use App\Domain\Contas\ContaAtual;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Domain\Protocolos\Models\Protocolo;
use App\Filament\Clinica\Resources\Protocolos\Pages\CreateProtocolo;
use App\Filament\Clinica\Resources\Protocolos\Pages\EditProtocolo;
use App\Filament\Clinica\Resources\Protocolos\Pages\ListProtocolos;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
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

/** Modelo de protocolo: etapas com o dia de cada uma e, se houver, a recorrência depois do fim. */
class ProtocoloResource extends Resource
{
    protected static ?string $model = Protocolo::class;

    protected static ?string $slug = 'protocolos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'protocolo';

    protected static ?string $pluralModelLabel = 'protocolos';

    protected static ?string $recordTitleAttribute = 'nome';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Protocolo')
                ->icon(Heroicon::OutlinedQueueList)->columnSpanFull()
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('nome')->label('Nome do protocolo')->required()->maxLength(120)->autofocus()
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('conta_id', app(ContaAtual::class)->id())),
                    TextInput::make('recorrencia_meses')->label('Repetir a cada (meses)')->numeric()->minValue(1)->maxValue(60)
                        ->helperText('Depois da última etapa, o sistema avisa quando o paciente deve recomeçar. Deixe vazio se não repete.'),
                    Textarea::make('descricao')->label('Descrição')->rows(2)->columnSpanFull(),
                    Toggle::make('ativo')->label('Ativo')->default(true),
                ]),
            Section::make('Etapas')
                ->icon(Heroicon::OutlinedCalendarDays)->columnSpanFull()
                ->description('Cada etapa vira um atendimento na agenda. O dia é contado a partir do início (0 = no dia do início).')
                ->schema([
                    Repeater::make('etapas')
                        ->relationship()
                        ->label('')
                        ->orderColumn('ordem')
                        ->addActionLabel('Adicionar etapa')
                        ->minItems(1)
                        ->defaultItems(1)
                        ->columns(['default' => 1, 'md' => 3])
                        ->schema([
                            TextInput::make('titulo')->label('Etapa')->required()->maxLength(120)->placeholder('Ex.: Sessão 1, Revisão'),
                            Select::make('procedimento_id')->label('Procedimento')
                                ->options(fn () => Procedimento::query()->where('ativo', true)->orderBy('nome')->pluck('nome', 'id'))
                                ->searchable(),
                            TextInput::make('dias_apos_inicio')->label('Dia')->numeric()->minValue(0)->maxValue(1000)->default(0)->required()
                                ->suffix('dias após o início'),
                            Textarea::make('observacoes')->label('Observações')->rows(1)->columnSpanFull(),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('etapas')->withCount('etapas'))
            ->columns([
                TextColumn::make('nome')->label('Protocolo')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('etapas_count')->label('Etapas')->badge()->color('gray'),
                TextColumn::make('duracao')->label('Duração')->state(fn (Protocolo $r) => $r->duracaoTexto()),
                TextColumn::make('recorrencia_meses')->label('Repete')
                    ->formatStateUsing(fn ($state) => $state ? "a cada {$state} ".($state == 1 ? 'mês' : 'meses') : '—'),
                IconColumn::make('ativo')->label('Ativo')->boolean(),
            ])
            ->defaultSort('nome')
            ->recordUrl(fn (Protocolo $r) => static::getUrl('edit', ['record' => $r]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProtocolos::route('/'),
            'create' => CreateProtocolo::route('/novo'),
            'edit' => EditProtocolo::route('/{record}/editar'),
        ];
    }
}
