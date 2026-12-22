<?php

namespace App\Filament\Clinica\Resources\Financeiro;

use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Models\Pacote;
use App\Domain\Financeiro\Models\PacoteItem;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Componentes\CampoDinheiro;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreatePacote;
use App\Filament\Clinica\Resources\Financeiro\Pages\EditPacote;
use App\Filament\Clinica\Resources\Financeiro\Pages\ListPacotes;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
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

/** O que a clínica vende em sessões. Não se exclui, só se desativa. */
class PacoteResource extends Resource
{
    protected static ?string $model = Pacote::class;

    protected static ?string $slug = 'pacotes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'pacote';

    protected static ?string $pluralModelLabel = 'pacotes';

    protected static ?string $navigationLabel = 'Pacotes de sessões';

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::administra(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pacote')->icon(Heroicon::OutlinedGift)->columnSpanFull()->columns(['default' => 1, 'md' => 2])
                ->description('Mudar o cadastro não altera os pacotes já vendidos.')
                ->schema([
                    TextInput::make('nome')->label('Nome')->required()->maxLength(120)->autofocus()->placeholder('Ex.: Limpeza de pele 10x')
                        ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('conta_id', app(ContaAtual::class)->id())),
                    CampoDinheiro::make('preco')->label('Preço do pacote')->required(),
                    Repeater::make('itens')->label('Procedimentos')->relationship()->columnSpanFull()
                        ->addActionLabel('Adicionar procedimento')->minItems(1)->defaultItems(1)->reorderable(false)
                        ->columns(['default' => 3])
                        ->schema([
                            // Numa linha já gravada não muda: trocar duas entre si repetiria o procedimento no meio da gravação.
                            Select::make('procedimento_id')->label('Procedimento')->required()->searchable()->distinct()
                                ->disabled(fn ($record) => $record instanceof PacoteItem)
                                ->options(fn ($state) => Procedimento::query()->where(fn ($query) => $query->where('ativo', true)->orWhere('id', $state))->orderBy('nome')->pluck('nome', 'id'))
                                ->columnSpan(['default' => 2]),
                            TextInput::make('sessoes')->label('Sessões')->integer()->minValue(1)->maxValue(100)->default(10)->required(),
                        ]),
                    TextInput::make('validade_meses')->label('Validade')->suffix('meses')->integer()->minValue(1)->maxValue(120)
                        ->helperText('Conta a partir da venda. Em branco, não vence.'),
                    Toggle::make('ativo')->label('Ativo (aparece ao vender)')->default(true)->inline(false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('itens.procedimento'))
            ->columns([
                TextColumn::make('nome')->label('Pacote')->searchable()->sortable()->weight('semibold')
                    ->description(fn (Pacote $record) => $record->resumo()),
                TextColumn::make('preco')->label('Preço')->money('BRL')->sortable(),
                TextColumn::make('validade_meses')->label('Validade')->placeholder('Não vence')
                    ->formatStateUsing(fn ($state) => $state.((int) $state === 1 ? ' mês' : ' meses')),
                IconColumn::make('ativo')->label('Ativo')->boolean(),
            ])
            ->defaultSort('nome')
            ->recordUrl(fn (Pacote $record) => static::getUrl('edit', ['record' => $record]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()])
            ->emptyStateHeading('Nenhum pacote ainda')
            ->emptyStateDescription('Cadastre um pacote para vendê-lo em "Nova venda".');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPacotes::route('/'),
            'create' => CreatePacote::route('/novo'),
            'edit' => EditPacote::route('/{record}/editar'),
        ];
    }
}
