<?php

namespace App\Filament\Clinica\Resources\Exames;

use App\Domain\Exames\Models\Exame;
use App\Domain\Exames\Models\ResultadoExame;
use App\Domain\Exames\Models\SolicitacaoExame;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Resources\Exames\Pages\CreateSolicitacaoExame;
use App\Filament\Clinica\Resources\Exames\Pages\EditSolicitacaoExame;
use App\Filament\Clinica\Resources\Exames\Pages\ListSolicitacoesExame;
use App\Models\User;
use App\Support\Fuso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class SolicitacaoExameResource extends Resource
{
    protected static ?string $model = SolicitacaoExame::class;

    protected static ?string $slug = 'solicitacoes-de-exames';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Atendimento';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'solicitação de exames';

    protected static ?string $pluralModelLabel = 'solicitações de exames';

    protected static ?string $navigationLabel = 'Solicitar exames';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Solicitação')
                ->icon(Heroicon::OutlinedClipboardDocumentList)->columnSpanFull()
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    Select::make('paciente_id')
                        ->label('Paciente')
                        ->options(fn () => Paciente::query()->orderBy('nome')->pluck('nome', 'id'))
                        ->searchable()->required()
                        ->default(fn () => request()->query('paciente')),
                    DatePicker::make('solicitada_em')->label('Data')->native(false)->displayFormat('d/m/Y')->default(fn () => Fuso::hoje())->required(),
                    CheckboxList::make('exames')
                        ->label('Exames a solicitar')
                        ->relationship('exames', 'nome', fn ($query) => $query->where('ativo', true)->orderBy('categoria')->orderBy('nome'))
                        ->searchable()
                        ->columns(['default' => 1, 'md' => 2])
                        ->bulkToggleable()
                        ->required()
                        ->noSearchResultsMessage('Nenhum exame encontrado.')
                        ->helperText('Não achou? Cadastre em Cadastros → Exames (catálogo), ou carregue os exames sugeridos por lá.')
                        ->columnSpanFull(),
                    Textarea::make('indicacao')->label('Indicação clínica')->rows(2)->columnSpanFull()
                        ->helperText('Opcional. Ex.: avaliação de vitaminas antes de iniciar o tratamento.'),
                    Textarea::make('observacoes')->label('Observações')->rows(2)->columnSpanFull(),
                    Select::make('profissional_id')
                        ->label('Profissional solicitante')
                        ->options(fn () => User::query()->where('conta_id', auth()->user()->conta_id)->where('ativo', true)->orderBy('name')->pluck('name', 'id'))
                        ->default(fn () => auth()->id())
                        ->searchable(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('solicitada_em')->label('Data')->date('d/m/Y')->sortable(),
                TextColumn::make('paciente.nome')->label('Paciente')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('exames.nome')->label('Exames')->badge()->color('gray')->limitList(3)->expandableLimitedList()->visibleFrom('xl'),
                TextColumn::make('resultados_count')->label('Resultados')->counts('resultados')
                    ->badge()->color(fn ($state) => $state > 0 ? 'success' : 'warning')
                    ->formatStateUsing(fn ($state) => $state > 0 ? "{$state} recebido(s)" : 'Aguardando'),
            ])
            ->defaultSort('solicitada_em', 'desc')
            ->recordUrl(null)
            ->emptyStateHeading('Nenhuma solicitação ainda')
            ->emptyStateDescription('Escolha o paciente e marque os exames: o PDF sai pronto para imprimir ou enviar.')
            ->recordActions([
                Action::make('pdf')
                    ->label('PDF')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->color('primary')
                    ->url(fn (SolicitacaoExame $r) => route('solicitacoes-exame.pdf', $r), shouldOpenInNewTab: true),
                ActionGroup::make([
                    Action::make('receber')
                        ->label('Anexar resultado')
                        ->icon(Heroicon::OutlinedPaperClip)
                        ->modalHeading(fn (SolicitacaoExame $r) => 'Resultado · '.$r->paciente?->nome)
                        ->modalSubmitActionLabel('Salvar resultado')
                        ->schema(ResultadoExameResource::camposArquivo())
                        ->action(function (SolicitacaoExame $record, array $data): void {
                            ResultadoExame::create($data + [
                                'paciente_id' => $record->paciente_id,
                                'solicitacao_exame_id' => $record->id,
                                'enviado_por' => auth()->id(),
                            ]);

                            Notification::make()->title('Resultado salvo')->success()->send();
                        }),
                    EditAction::make()->label('Editar'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSolicitacoesExame::route('/'),
            'create' => CreateSolicitacaoExame::route('/novo'),
            'edit' => EditSolicitacaoExame::route('/{record}/editar'),
        ];
    }
}
