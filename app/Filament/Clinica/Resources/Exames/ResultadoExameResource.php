<?php

namespace App\Filament\Clinica\Resources\Exames;

use App\Domain\Contas\ContaAtual;
use App\Domain\Exames\Models\Exame;
use App\Domain\Exames\Models\ResultadoExame;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Resources\Exames\Pages\CreateResultadoExame;
use App\Filament\Clinica\Resources\Exames\Pages\EditResultadoExame;
use App\Filament\Clinica\Resources\Exames\Pages\ListResultadosExame;
use App\Support\Fuso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Resultados de exames que a clínica recebe (do paciente ou do laboratório). Arquivos ficam em disco privado. */
class ResultadoExameResource extends Resource
{
    protected static ?string $model = ResultadoExame::class;

    protected static ?string $slug = 'resultados-de-exames';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentArrowUp;

    protected static string|UnitEnum|null $navigationGroup = 'Atendimento';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'resultado de exame';

    protected static ?string $pluralModelLabel = 'resultados de exames';

    protected static ?string $navigationLabel = 'Resultados de exames';

    /** Campos de envio, compartilhados com as ações rápidas (paciente, solicitação). */
    public static function camposArquivo(): array
    {
        return [
            FileUpload::make('arquivo')
                ->label('Arquivo do exame (PDF ou foto)')
                ->disk('docs')
                ->directory(fn () => 'resultados/'.app(ContaAtual::class)->id())
                ->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                ->maxSize(20480)
                ->storeFileNamesIn('nome_original')
                ->required()
                ->helperText('Aceita PDF, JPG ou PNG, até 20 MB. Do celular, dá para tirar a foto na hora.')
                ->columnSpanFull(),
            DatePicker::make('coletado_em')->label('Data da coleta')->native(false)->displayFormat('d/m/Y')->maxDate(fn () => Fuso::hoje()),
            Textarea::make('observacoes')->label('Observações')->rows(2)->columnSpanFull(),
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $n = ResultadoExame::where('origem', 'paciente')->whereNull('revisado_em')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Exames enviados por pacientes, ainda não conferidos';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Resultado de exame')
                ->icon(Heroicon::OutlinedDocumentArrowUp)
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    Select::make('paciente_id')
                        ->label('Paciente')
                        ->options(fn () => Paciente::query()->orderBy('nome')->pluck('nome', 'id'))
                        ->searchable()->required()
                        ->default(fn () => request()->query('paciente')),
                    Select::make('exame_id')
                        ->label('Exame')
                        ->options(fn () => Exame::query()->where('ativo', true)->orderBy('nome')->pluck('nome', 'id'))
                        ->searchable()
                        ->helperText('Opcional. Deixe vazio se o arquivo reúne vários exames.'),
                    ...static::camposArquivo(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('coletado_em')->label('Coleta')->date('d/m/Y')->placeholder('—')->sortable(),
                TextColumn::make('paciente.nome')->label('Paciente')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('exame.nome')->label('Exame')->placeholder('Vários / não informado'),
                TextColumn::make('origem')->label('Origem')->badge()
                    ->color(fn ($state, ResultadoExame $r) => $state === 'paciente' && $r->revisado_em === null ? 'warning' : 'gray')
                    ->formatStateUsing(fn ($state, ResultadoExame $r) => $state === 'paciente' ? ($r->revisado_em === null ? 'Novo do paciente' : 'Paciente') : 'Clínica'),
                TextColumn::make('created_at')->label('Recebido em')->dateTime('d/m/Y H:i')->timezone(Fuso::nome())->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (ResultadoExame $r) => static::getUrl('edit', ['record' => $r]))
            ->emptyStateHeading('Nenhum resultado recebido')
            ->emptyStateDescription('Anexe o exame que o paciente trouxe ou enviou.')
            ->recordActions([
                Action::make('abrir')
                    ->label('Abrir')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('primary')
                    ->url(fn (ResultadoExame $r) => route('resultados-exame.arquivo', $r), shouldOpenInNewTab: true),
                EditAction::make()->label('Editar')->iconButton(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListResultadosExame::route('/'),
            'create' => CreateResultadoExame::route('/novo'),
            'edit' => EditResultadoExame::route('/{record}/editar'),
        ];
    }
}
