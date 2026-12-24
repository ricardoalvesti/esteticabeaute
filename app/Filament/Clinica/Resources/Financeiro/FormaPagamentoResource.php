<?php

namespace App\Filament\Clinica\Resources\Financeiro;

use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Models\FormaPagamento;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Financeiro\TipoForma;
use App\Filament\Clinica\Resources\Financeiro\Pages\CreateFormaPagamento;
use App\Filament\Clinica\Resources\Financeiro\Pages\EditFormaPagamento;
use App\Filament\Clinica\Resources\Financeiro\Pages\ListFormasPagamento;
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

class FormaPagamentoResource extends Resource
{
    protected static ?string $model = FormaPagamento::class;

    protected static ?string $slug = 'formas-de-pagamento';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    /** Fica na lista de Configurações, não no menu. */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'forma de pagamento';

    protected static ?string $pluralModelLabel = 'formas de pagamento';

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::administra(auth()->user());
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Forma de pagamento')->icon(Heroicon::OutlinedCreditCard)->columnSpanFull()->columns(['default' => 1, 'md' => 2])->schema([
                TextInput::make('nome')->label('Nome')->required()->maxLength(60)->autofocus()->placeholder('Ex.: Crédito em 3 vezes')
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('conta_id', app(ContaAtual::class)->id())),
                Select::make('tipo')->label('Tipo')->options(TipoForma::class)->native(false)->required(),
                TextInput::make('taxa_percentual')->label('Taxa da maquininha')->suffix('%')->numeric()->step(0.01)->minValue(0)->maxValue(99.99)->default(0)->required()
                    ->helperText('Descontada para calcular quanto entra de verdade.'),
                TextInput::make('dias_para_receber')->label('Cai na conta em')->suffix('dias')->integer()->minValue(0)->maxValue(400)->default(0)->required(),
                TextInput::make('ordem')->label('Ordem na tela')->integer()->minValue(0)->maxValue(999)->default(99)->required()
                    ->helperText('A de número menor aparece primeiro.'),
                Toggle::make('ativo')->label('Ativa (aparece ao receber)')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')->label('Forma')->searchable()->weight('semibold'),
                TextColumn::make('tipo')->label('Tipo')->badge()->color('gray'),
                TextColumn::make('taxa_percentual')->label('Taxa')->formatStateUsing(fn ($state) => str_replace('.', ',', $state).'%'),
                TextColumn::make('dias_para_receber')->label('Cai na conta')->formatStateUsing(fn ($state) => match ((int) $state) {
                    0 => 'na hora', 1 => 'em 1 dia', default => "em {$state} dias"
                }),
                IconColumn::make('ativo')->label('Ativa')->boolean(),
            ])
            ->defaultSort('ordem')
            ->recordUrl(fn (FormaPagamento $record) => static::getUrl('edit', ['record' => $record]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFormasPagamento::route('/'),
            'create' => CreateFormaPagamento::route('/nova'),
            'edit' => EditFormaPagamento::route('/{record}/editar'),
        ];
    }
}
