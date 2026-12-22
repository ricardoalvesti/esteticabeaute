<?php

namespace App\Filament\Clinica\Resources\Financeiro;

use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Exceptions\VendaInvalida;
use App\Domain\Financeiro\Models\RegraComissao;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Financeiro\RegrasComissao;
use App\Domain\Financeiro\TipoItem;
use App\Filament\Clinica\Componentes\CampoDinheiro;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreateRegraComissao;
use App\Filament\Clinica\Resources\Financeiro\Pages\EditRegraComissao;
use App\Filament\Clinica\Resources\Financeiro\Pages\ListRegrasComissao;
use App\Models\User;
use App\Support\Dinheiro;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class RegraComissaoResource extends Resource
{
    protected static ?string $model = RegraComissao::class;

    protected static ?string $slug = 'regras-de-comissao';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 8;

    protected static ?string $navigationLabel = 'Regras de comissão';

    protected static ?string $modelLabel = 'regra de comissão';

    protected static ?string $pluralModelLabel = 'regras de comissão';

    private const TIPOS = ['procedimento' => 'Procedimentos', 'exame' => 'Exames', 'produto' => 'Produtos'];

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::administra(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Regra')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->columns(['default' => 1, 'md' => 2])->schema([
                Select::make('profissional_id')->label('Quem')->placeholder('Todos os profissionais')->searchable()
                    ->options(fn () => User::query()->where('conta_id', app(ContaAtual::class)->id())->orderBy('name')->pluck('name', 'id')),
                Select::make('tipo_item')->label('Em quê')->placeholder('Tudo')->options(self::TIPOS)->live(),
                ...array_map(fn (string $tipo) => Select::make($tipo.'_id')->label('Qual '.($tipo === 'exame' ? 'exame' : $tipo))->placeholder('Todos')->searchable()
                    ->options(fn () => TipoItem::from($tipo)->modelo()::query()->get()->mapWithKeys(fn ($m) => [$m->getKey() => TipoItem::from($tipo)->descricaoDe($m)]))
                    ->visible(fn (Get $get) => $get('tipo_item') === $tipo), array_keys(self::TIPOS)),
                ToggleButtons::make('forma')->label('Como')->options(['percentual' => 'Porcentagem', 'valor' => 'Valor fixo'])->default('percentual')->inline()->required()->live(),
                CampoDinheiro::make('valor')->label(fn (Get $get) => $get('forma') === 'valor' ? 'Valor por unidade' : 'Porcentagem')
                    ->prefix(fn (Get $get) => $get('forma') === 'valor' ? 'R$' : '%')->required(),
                Toggle::make('ativo')->label('Ativa')->default(true)->inline(false),
            ]),
        ]);
    }

    /** O que vem do formulário, pronto para gravar; só ids da própria clínica. */
    public static function preparar(array $data): array
    {
        $data['valor'] = Dinheiro::paraBanco(Dinheiro::doBanco($data['valor']));

        foreach (array_keys(self::TIPOS) as $tipo) {
            $data[$tipo.'_id'] = ($data['tipo_item'] ?? null) === $tipo ? ($data[$tipo.'_id'] ?? null) : null;
        }

        try {
            RegrasComissao::conferir($data);
        } catch (VendaInvalida $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            throw new Halt;
        }

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['profissional', 'procedimento', 'exame', 'produto']))
            ->columns([
                TextColumn::make('quem')->label('Quem')->weight('semibold')->state(fn (RegraComissao $record) => $record->profissional?->name ?? 'Todos'),
                TextColumn::make('oque')->label('Em quê')->state(fn (RegraComissao $record) => $record->tipo_item === null ? 'Tudo'
                    : (($item = $record->{$record->tipo_item}) ? TipoItem::from($record->tipo_item)->descricaoDe($item) : self::TIPOS[$record->tipo_item])),
                TextColumn::make('paga')->label('Paga')->state(fn (RegraComissao $record) => $record->forma === 'valor'
                    ? Dinheiro::formatar(Dinheiro::doBanco($record->valor)) : rtrim(rtrim(number_format((float) $record->valor, 2, ',', ''), '0'), ',').'%'),
                IconColumn::make('ativo')->label('Ativa')->boolean(),
            ])
            ->recordUrl(fn (RegraComissao $record) => static::getUrl('edit', ['record' => $record]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()])
            ->emptyStateHeading('Nenhuma regra ainda')
            ->emptyStateDescription('Sem regra, ninguém ganha comissão.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRegrasComissao::route('/'),
            'create' => CreateRegraComissao::route('/nova'),
            'edit' => EditRegraComissao::route('/{record}/editar'),
        ];
    }
}
