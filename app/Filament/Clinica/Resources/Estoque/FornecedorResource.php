<?php

namespace App\Filament\Clinica\Resources\Estoque;

use App\Domain\Contas\ContaAtual;
use App\Domain\Estoque\Models\Fornecedor;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Filament\Clinica\Resources\Estoque\Pages\CreateFornecedor;
use App\Filament\Clinica\Resources\Estoque\Pages\EditFornecedor;
use App\Filament\Clinica\Resources\Estoque\Pages\ListFornecedores;
use App\Support\Mascaras;
use BackedEnum;
use Filament\Actions\EditAction;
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

/** De quem a clínica compra. Não se exclui, só se desativa. */
class FornecedorResource extends Resource
{
    protected static ?string $model = Fornecedor::class;

    protected static ?string $slug = 'fornecedores';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 8;

    protected static ?string $modelLabel = 'fornecedor';

    protected static ?string $pluralModelLabel = 'fornecedores';

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::administra(auth()->user());
    }

    public static function campoNome(): TextInput
    {
        return TextInput::make('nome')->label('Nome')->required()->maxLength(120)->autofocus()
            ->unique(table: Fornecedor::class, ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('conta_id', app(ContaAtual::class)->id()));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Fornecedor')->icon(Heroicon::OutlinedTruck)->columnSpanFull()->columns(['default' => 1, 'md' => 2])->schema([
                self::campoNome(),
                TextInput::make('documento')->label('CNPJ ou CPF')->maxLength(20),
                TextInput::make('telefone')->label('Telefone')->tel()->mask(Mascaras::telefone()),
                TextInput::make('email')->label('E-mail')->email()->maxLength(150),
                Textarea::make('observacoes')->label('Observações')->rows(2)->maxLength(1000),
                Toggle::make('ativo')->label('Ativo (aparece ao lançar compra)')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')->label('Fornecedor')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('telefone')->label('Telefone')->placeholder('—'),
                TextColumn::make('documento')->label('CNPJ ou CPF')->placeholder('—')->toggleable(),
                IconColumn::make('ativo')->label('Ativo')->boolean(),
            ])
            ->defaultSort('nome')
            ->recordUrl(fn (Fornecedor $record) => static::getUrl('edit', ['record' => $record]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()])
            ->emptyStateHeading('Nenhum fornecedor ainda')
            ->emptyStateDescription('Você também pode criar o fornecedor na hora, ao lançar uma compra.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFornecedores::route('/'),
            'create' => CreateFornecedor::route('/novo'),
            'edit' => EditFornecedor::route('/{record}/editar'),
        ];
    }
}
