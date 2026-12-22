<?php

namespace App\Filament\Clinica\Resources\Estoque;

use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Estoque\Models\EstoqueLote;
use App\Domain\Fichas\PermissoesFicha;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Produtos\Models\Produto;
use App\Filament\Clinica\Resources\Estoque\Pages\ListEstoque;
use App\Support\Dinheiro;
use App\Support\Fuso;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use UnitEnum;

/** Saldo dos produtos que a clínica escolheu controlar. Quem aplica conta e descarta; a recepção só consulta. */
class EstoqueResource extends Resource
{
    protected static ?string $model = Produto::class;

    protected static ?string $slug = 'estoque';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'estoque';

    protected static ?string $pluralModelLabel = 'estoque';

    protected static ?string $navigationLabel = 'Estoque';

    protected static bool $isGloballySearchable = false;

    /** Desligado, só o administrador vê a tela, para poder ligar. */
    public static function canAccess(): bool
    {
        $u = auth()->user();

        return PermissoesFinanceiro::administra($u) || PermissoesFinanceiro::consultaEstoque($u);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->when(! EstoqueFluxo::ligado(), fn (Builder $query) => $query->whereRaw('false'))->comEstoque();
    }

    public static function table(Table $table): Table
    {
        $ligado = EstoqueFluxo::ligado();

        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('marca'))
            ->columns([
                TextColumn::make('descricao')->label('Produto')->searchable()->sortable()->weight('semibold')
                    ->description(fn (Produto $record) => $record->marca?->nome),
                TextColumn::make('saldo_soma')->label('Saldo')->badge()->sortable()
                    ->state(fn (Produto $record) => $record->quantidade(Dinheiro::doBanco($record->saldo_soma)))
                    ->color(fn (Produto $record) => match (true) {
                        $record->estoqueBaixo() => 'danger',
                        Dinheiro::doBanco($record->saldo_soma) === 0 => 'gray',
                        default => 'success',
                    }),
                TextColumn::make('estoque_minimo')->label('Mínimo')->placeholder('—')->visibleFrom('md')
                    ->formatStateUsing(fn (Produto $record) => $record->quantidade(Dinheiro::doBanco($record->estoque_minimo))),
                TextColumn::make('proxima_validade')->label('Vence primeiro')->date('d/m/Y')->placeholder('—')->sortable()
                    ->color(fn (Produto $record) => match (true) {
                        $record->proxima_validade === null => null,
                        $record->proxima_validade < Fuso::hoje()->toDateString() => 'danger',
                        $record->proxima_validade <= Fuso::hoje()->addDays(EstoqueLote::DIAS_DE_AVISO)->toDateString() => 'warning',
                        default => null,
                    }),
                TextColumn::make('valor_em_estoque')->label('Valor em estoque')->money('BRL')->placeholder('—')->visibleFrom('md')
                    ->visible(fn () => PermissoesFinanceiro::administra(auth()->user())),
            ])
            ->defaultSort('descricao')
            ->recordUrl(null)
            ->recordActions([self::contar(), self::descartar(), self::movimentos()])
            ->emptyStateHeading($ligado ? 'Nenhum produto aqui' : 'O controle de estoque está desligado')
            ->emptyStateDescription($ligado ? 'Escolha em "Configurar" os produtos que a clínica quer controlar.' : 'Toque em "Configurar" para ligar e escolher os produtos. O resto do sistema funciona igual sem ele.');
    }

    private static function mexe(): bool
    {
        return PermissoesFicha::aplica(auth()->user()) && PermissoesFinanceiro::consultaEstoque(auth()->user());
    }

    private static function contar(): Action
    {
        return Action::make('contar')->label('Contar')->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->visible(fn () => self::mexe())->authorize(fn () => self::mexe())
            ->modalHeading(fn (Produto $record) => 'Contar '.$record->descricao)
            ->modalDescription(fn (Produto $record) => 'O sistema mostra '.$record->quantidade(EstoqueFluxo::saldo($record)).'. Informe quanto há de verdade.')
            ->modalSubmitActionLabel('Salvar contagem')
            ->schema([
                TextInput::make('quantidade')->label('Quantidade contada')->numeric()->step('any')->minValue(0)->maxValue(9999999)->required()->autofocus()
                    ->suffix(fn (Produto $record) => $record->unidade),
                // Sem isto o custo do que for usado não tem como ser calculado.
                TextInput::make('conteudo')->label('Quanto vem em cada frasco ou seringa')->numeric()->step('any')->minValue(0.01)->maxValue(9999999)->required()
                    ->suffix(fn (Produto $record) => $record->unidade)->visible(fn (Produto $record) => $record->faltaConteudo()),
                TextInput::make('lote')->label('Lote')->maxLength(60)->helperText('Lote e validade só são usados se houver mais do que o sistema mostra.'),
                DatePicker::make('validade')->label('Validade')->native(false)->displayFormat('d/m/Y'),
            ])
            ->action(fn (Produto $record, array $data, Action $action) => self::tentar($action, 'Contagem salva', function () use ($record, $data) {
                filled($data['conteudo'] ?? null) && Produto::findOrFail($record->id)->update(['conteudo' => $data['conteudo']]);
                EstoqueFluxo::contar($record, Dinheiro::doBanco((string) $data['quantidade']), auth()->user(), $data['lote'] ?? null, empty($data['validade']) ? null : Carbon::parse($data['validade']));
            }));
    }

    private static function descartar(): Action
    {
        return Action::make('descartar')->label('Descartar')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->visible(fn (Produto $record) => self::mexe() && Dinheiro::doBanco($record->saldo_soma) > 0)->authorize(fn () => self::mexe())
            ->modalHeading(fn (Produto $record) => 'Descartar '.$record->descricao)
            ->modalSubmitActionLabel('Descartar')
            ->schema([
                Select::make('lote_id')->label('Lote')->required()->native(false)->selectablePlaceholder(false)
                    ->options(fn (Produto $record) => EstoqueLote::comSaldo()->where('produto_id', $record->id)->orderByRaw('validade asc nulls last')->orderBy('id')->get()
                        ->mapWithKeys(fn (EstoqueLote $l) => [$l->id => implode(' · ', array_filter([$l->lote ?? 'Sem lote', $l->validade ? 'vence '.$l->validade->format('d/m/Y') : null, $record->quantidade($l->saldo())]))])),
                TextInput::make('quantidade')->label('Quantidade')->numeric()->step('any')->minValue(0.01)->maxValue(9999999)->required()->suffix(fn (Produto $record) => $record->unidade),
                TextInput::make('motivo')->label('Motivo')->required()->maxLength(200)->datalist(['Vencido', 'Sobra do frasco', 'Quebrou']),
            ])
            ->action(fn (Produto $record, array $data, Action $action) => self::tentar($action, 'Descarte registrado', fn () => EstoqueFluxo::descartar(
                EstoqueLote::where('produto_id', $record->id)->findOrFail($data['lote_id']), Dinheiro::doBanco((string) $data['quantidade']), auth()->user(), $data['motivo'],
            )));
    }

    private static function movimentos(): Action
    {
        return Action::make('movimentos')->label('Movimentos')->icon(Heroicon::OutlinedClock)->color('gray')
            ->modalHeading(fn (Produto $record) => $record->descricao)->modalSubmitAction(false)->modalCancelActionLabel('Fechar')
            ->modalContent(fn (Produto $record) => view('filament.estoque.movimentos', [
                'produto' => $record,
                'movimentos' => $record->movimentosDeEstoque()->with(['lote', 'mapa.paciente', 'vendaItem.venda', 'registradoPor'])->latest('dia')->latest('id')->limit(50)->get(),
            ]));
    }

    private static function tentar(Action $action, string $feito, Closure $fazer): void
    {
        try {
            $fazer();
        } catch (VendaInvalida $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            $action->halt();
        }

        Notification::make()->title($feito)->success()->send();
    }

    public static function getPages(): array
    {
        return ['index' => ListEstoque::route('/')];
    }
}
