<?php

namespace App\Filament\Clinica\Resources\Fichas;

use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Fichas\PermissoesFicha;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Fichas\TipoPlano;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Resources\Fichas\Pages\Anamnese;
use App\Filament\Clinica\Resources\Fichas\Pages\Aplicacao;
use App\Filament\Clinica\Resources\Fichas\Pages\CreateFicha;
use App\Filament\Clinica\Resources\Fichas\Pages\ListFichas;
use App\Filament\Clinica\Resources\Fichas\Pages\VerFicha;
use App\Support\Fuso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Fichas de anamnese: dados de saúde, então o acesso depende do perfil (PermissoesFicha). */
class FichaResource extends Resource
{
    protected static ?string $model = Ficha::class;

    protected static ?string $slug = 'fichas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Atendimento';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'ficha de anamnese';

    protected static ?string $pluralModelLabel = 'fichas de anamnese';

    protected static ?string $navigationLabel = 'Fichas de anamnese';

    public static function canAccess(): bool
    {
        return PermissoesFicha::atende(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Nova ficha')
                ->icon(Heroicon::OutlinedClipboardDocumentCheck)->columnSpanFull()
                ->schema([
                    Hidden::make('atendimento_id'),
                    Select::make('paciente_id')
                        ->label('Paciente')
                        ->options(fn () => Paciente::query()->orderBy('nome')->pluck('nome', 'id'))
                        ->searchable()->required()->live(),
                    Radio::make('ficha_modelo_id')
                        ->label('Modelo da ficha')
                        ->options(fn () => FichaModelo::query()->where('ativo', true)->orderBy('nome')->pluck('nome', 'id'))
                        ->descriptions(fn () => FichaModelo::query()->where('ativo', true)->get()
                            ->mapWithKeys(fn (FichaModelo $m) => [$m->id => $m->tipo_plano->getLabel()])->all())
                        ->required()->live(),
                    Toggle::make('reaproveitar')
                        ->label(fn (Get $get) => 'Partir da última anamnese ('.Fuso::local(self::ultimaAnamnese($get)?->assinada_em)?->format('d/m/Y').')')
                        ->helperText('As respostas vêm preenchidas. O paciente revisa e assina de novo.')
                        ->default(true)
                        ->visible(fn (Get $get) => self::ultimaAnamnese($get) !== null),
                ]),
        ]);
    }

    /** Ficha ligada ao atendimento (a mais recente que vale), se já existe. */
    public static function fichaDoAtendimento(int $atendimentoId): ?Ficha
    {
        return Ficha::query()->where('atendimento_id', $atendimentoId)
            ->whereNotIn('status', [StatusFicha::Substituida, StatusFicha::Revogada])->latest('id')->first();
    }

    /** A partir do agendamento: continua a ficha que já existe ou começa uma nova ligada a ele. */
    public static function urlDoAtendimento(int $atendimentoId): string
    {
        $ficha = self::fichaDoAtendimento($atendimentoId);

        return match (true) {
            $ficha === null => self::getUrl('create', ['atendimento' => $atendimentoId]),
            $ficha->rascunho() => self::getUrl('anamnese', ['record' => $ficha]),
            default => self::getUrl('view', ['record' => $ficha]),
        };
    }

    /** Última ficha do paciente com o modelo escolhido, para oferecer reaproveitar. */
    public static function ultimaAnamnese(Get $get): ?Ficha
    {
        $paciente = Paciente::find((int) $get('paciente_id'));
        $modelo = FichaModelo::find((int) $get('ficha_modelo_id'));

        return $paciente && $modelo ? FichaFluxo::ultimaAnamnese($paciente, $modelo) : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('paciente'))
            ->columns([
                TextColumn::make('created_at')->label('Data')->date('d/m/Y')->timezone(Fuso::nome())->sortable(),
                TextColumn::make('paciente.nome')->label('Paciente')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('nome')->label('Ficha')->state(fn (Ficha $r) => $r->nome()),
                TextColumn::make('status')->label('Situação')->badge(),
                TextColumn::make('qtd_alertas')->label('Alertas')->badge()->color('danger')
                    ->state(fn (Ficha $r) => count($r->alertas ?? []) ?: null)->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(StatusFicha::class)->multiple(),
                TrashedFilter::make('excluidas')->label('Excluídas')
                    ->placeholder('Esconder excluídas')->trueLabel('Mostrar todas')->falseLabel('Só as excluídas'),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Ficha $r) => static::getUrl('view', ['record' => $r]))
            ->recordActions([static::acaoPrincipal(), static::acaoPdf(), static::acaoExcluir()])
            ->emptyStateHeading('Nenhuma ficha ainda')
            ->emptyStateDescription('Crie a primeira ficha antes do procedimento.');
    }

    public static function acaoPdf(): Action
    {
        return Action::make('pdf')->label('PDF')->icon(Heroicon::OutlinedPrinter)->color('gray')
            ->url(fn (Ficha $r) => route('fichas.pdf', $r->id), shouldOpenInNewTab: true);
    }

    public static function acaoExcluir(): Action
    {
        return Action::make('excluir')->label('Excluir')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->visible(fn (Ficha $record) => PermissoesFicha::exclui(auth()->user(), $record))
            ->requiresConfirmation()
            ->modalHeading('Excluir esta ficha?')
            ->modalDescription(fn (Ficha $record) => 'Ela sai das listas, mas continua guardada: use o filtro "Excluídas" para consultar.'
                .($record->versao_anterior_id ? ' A versão anterior continua como "Substituída" e não volta a valer.' : ''))
            ->modalSubmitActionLabel('Excluir')
            ->action(function (Ficha $record): void {
                try {
                    FichaFluxo::excluir($record, auth()->user());
                } catch (FichaInvalida|FichaTravada $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('Ficha excluída')->success()->send();
            });
    }

    /** O próximo passo de cada ficha, a um toque. */
    public static function acaoPrincipal(): Action
    {
        $passo = fn (Ficha $r) => match (true) {
            $r->trashed() => ['Abrir', 'view'],
            $r->rascunho() => ['Continuar', 'anamnese'],
            $r->status === StatusFicha::Assinada && PermissoesFicha::aplica(auth()->user()) && $r->tipoPlano() !== TipoPlano::Nenhum => ['Registrar aplicação', 'aplicacao'],
            default => ['Abrir', 'view'],
        };

        return Action::make('abrir')
            ->label(fn (Ficha $r) => $passo($r)[0])
            ->icon(Heroicon::OutlinedArrowRightCircle)
            ->url(fn (Ficha $r) => static::getUrl($passo($r)[1], ['record' => $r]));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFichas::route('/'),
            'create' => CreateFicha::route('/nova'),
            'view' => VerFicha::route('/{record}'),
            'anamnese' => Anamnese::route('/{record}/anamnese'),
            'aplicacao' => Aplicacao::route('/{record}/aplicacao'),
        ];
    }
}
