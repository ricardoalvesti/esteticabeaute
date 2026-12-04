<?php

namespace App\Filament\Clinica\Resources\Equipe;

use App\Domain\Acesso\PapelUsuario;
use App\Filament\Clinica\Resources\Equipe\Pages\CreateEquipe;
use App\Filament\Clinica\Resources\Equipe\Pages\EditEquipe;
use App\Filament\Clinica\Resources\Equipe\Pages\ListEquipe;
use App\Models\User;
use App\Rules\CpfValido;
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
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Equipe da clínica: só o administrador vê e edita. Cada clínica enxerga apenas os seus usuários. */
class EquipeResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Administração';

    protected static ?string $navigationLabel = 'Equipe';

    protected static ?string $modelLabel = 'usuário';

    protected static ?string $pluralModelLabel = 'equipe';

    protected static ?string $slug = 'equipe';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->ehAdmin();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('conta_id', auth()->user()?->conta_id);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Usuário')
                ->icon(Heroicon::OutlinedUserCircle)
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('name')->label('Nome')->required()->maxLength(120)->autofocus(),
                    TextInput::make('email')->label('E-mail de acesso')->email()->required()->maxLength(150)->unique(ignoreRecord: true),
                    Select::make('papel')->label('Função')->options(PapelUsuario::class)->required()->native(false)->default(PapelUsuario::Profissional),
                    TextInput::make('password')
                        ->label('Senha')
                        ->password()
                        ->revealable()
                        ->minLength(8)
                        ->required(fn (string $operation) => $operation === 'create')
                        ->dehydrated(fn ($state) => filled($state))
                        ->helperText(fn (string $operation) => $operation === 'edit' ? 'Deixe em branco para manter a senha atual.' : 'No mínimo 8 caracteres.'),
                    TextInput::make('conselho')->label('Conselho de classe')->placeholder('Ex.: CRBM, CRM, COREN')->maxLength(40),
                    TextInput::make('conselho_numero')->label('Nº de inscrição no conselho')->maxLength(40),
                    TextInput::make('cpf')->label('CPF (opcional)')->mask('999.999.999-99')->placeholder('000.000.000-00')->rules([new CpfValido])
                        ->helperText('O conselho e o CPF aparecem sob o nome nos documentos assinados.'),
                    Toggle::make('ativo')->label('Pode entrar no sistema')->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('email')->label('E-mail')->searchable(),
                TextColumn::make('papel')->label('Função')->badge(),
                IconColumn::make('ativo')->label('Ativo')->boolean(),
            ])
            ->defaultSort('name')
            ->recordUrl(fn (User $r) => static::getUrl('edit', ['record' => $r]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEquipe::route('/'),
            'create' => CreateEquipe::route('/novo'),
            'edit' => EditEquipe::route('/{record}/editar'),
        ];
    }
}
