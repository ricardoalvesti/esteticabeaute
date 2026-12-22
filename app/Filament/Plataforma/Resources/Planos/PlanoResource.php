<?php

namespace App\Filament\Plataforma\Resources\Planos;

use App\Domain\Planos\Models\Plano;
use App\Filament\Plataforma\Resources\Planos\Pages\CreatePlano;
use App\Filament\Plataforma\Resources\Planos\Pages\EditPlano;
use App\Filament\Plataforma\Resources\Planos\Pages\ListPlanos;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PlanoResource extends Resource
{
    protected static ?string $model = Plano::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Comercial';

    protected static ?string $modelLabel = 'plano';

    protected static ?string $pluralModelLabel = 'planos';

    protected static ?string $slug = 'planos';

    protected static ?string $recordTitleAttribute = 'nome';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Plano')
                ->icon(Heroicon::OutlinedTag)
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('nome')->label('Nome do plano')->required()->maxLength(80)->autofocus(),
                    TextInput::make('preco_mensal')->label('Preço mensal')->numeric()->prefix('R$')->minValue(0)->required()->default(0),
                    TextInput::make('limite_usuarios')->label('Limite de usuários')->numeric()->minValue(1)->helperText('Vazio = sem limite.'),
                    TextInput::make('limite_pacientes')->label('Limite de pacientes')->numeric()->minValue(1)->helperText('Vazio = sem limite.'),
                    Toggle::make('modulo_financeiro')->label('Inclui o financeiro')->default(true)
                        ->helperText('Desligado, as clínicas deste plano não veem vendas nem contas a receber.'),
                    Toggle::make('ativo')->label('Disponível para venda')->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')->label('Plano')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('preco_mensal')->label('Mensalidade')->money('BRL')->sortable(),
                TextColumn::make('limite_usuarios')->label('Usuários')->placeholder('Ilimitado'),
                TextColumn::make('limite_pacientes')->label('Pacientes')->placeholder('Ilimitado'),
                TextColumn::make('contas_count')->label('Clínicas')->counts('contas'),
                IconColumn::make('modulo_financeiro')->label('Financeiro')->boolean(),
                IconColumn::make('ativo')->label('À venda')->boolean(),
            ])
            ->defaultSort('preco_mensal')
            ->recordUrl(fn (Plano $r) => static::getUrl('edit', ['record' => $r]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlanos::route('/'),
            'create' => CreatePlano::route('/novo'),
            'edit' => EditPlano::route('/{record}/editar'),
        ];
    }
}
