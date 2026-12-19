<?php

namespace App\Filament\Plataforma\Resources\Clinicas;

use App\Domain\Contas\Models\Conta;
use App\Domain\Contas\StatusConta;
use App\Filament\Plataforma\Resources\Clinicas\Pages\CreateClinica;
use App\Filament\Plataforma\Resources\Clinicas\Pages\EditClinica;
use App\Filament\Plataforma\Resources\Clinicas\Pages\ListClinicas;
use App\Support\Fuso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Clientes do sistema: as clínicas. Cadastro, plano, situação (teste, ativa, suspensa) e primeiro acesso. */
class ClinicaResource extends Resource
{
    protected static ?string $model = Conta::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Clientes';

    protected static ?string $navigationLabel = 'Clínicas';

    protected static ?string $modelLabel = 'clínica';

    protected static ?string $pluralModelLabel = 'clínicas';

    protected static ?string $slug = 'clinicas';

    protected static ?string $recordTitleAttribute = 'nome';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Clínica')
                ->icon(Heroicon::OutlinedBuildingStorefront)
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('nome')->label('Nome da clínica')->required()->maxLength(150)->autofocus()->columnSpanFull(),
                    TextInput::make('documento')->label('CNPJ ou CPF')->mask(\App\Support\Mascaras::documento())->placeholder('000.000.000-00')->maxLength(18),
                    TextInput::make('telefone')->label('Telefone / WhatsApp')->tel()->mask(\App\Support\Mascaras::telefone()),
                    TextInput::make('email')->label('E-mail de contato')->email()->columnSpanFull(),
                ]),
            Section::make('Contrato')
                ->icon(Heroicon::OutlinedCreditCard)
                ->columns(['default' => 1, 'md' => 3])
                ->schema([
                    Select::make('plano_id')->label('Plano')->relationship('plano', 'nome')->searchable()->preload(),
                    Select::make('status')->label('Situação')->options(StatusConta::class)->default(StatusConta::Teste)->required()->native(false),
                    DatePicker::make('teste_ate')->label('Teste até')->native(false)->displayFormat('d/m/Y')
                        ->default(fn () => Fuso::hoje()->addDays(14)),
                    Textarea::make('observacoes')->label('Anotações internas')->rows(3)->columnSpanFull(),
                ]),
            // Só na criação: o primeiro acesso da clínica (administrador).
            Section::make('Primeiro acesso da clínica')
                ->description('Cria o administrador que vai configurar a clínica. Ele troca a senha depois.')
                ->icon(Heroicon::OutlinedKey)
                ->columns(['default' => 1, 'md' => 3])
                ->visibleOn('create')
                ->schema([
                    TextInput::make('admin_nome')->label('Nome do administrador')->required()->dehydrated(false),
                    TextInput::make('admin_email')->label('E-mail de acesso')->email()->required()->dehydrated(false)
                        ->unique(table: 'users', column: 'email'),
                    TextInput::make('admin_senha')->label('Senha inicial')->password()->revealable()->minLength(8)->required()->dehydrated(false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')->label('Clínica')->searchable()->sortable()->weight('semibold')
                    ->description(fn (Conta $r) => $r->email),
                TextColumn::make('plano.nome')->label('Plano')->placeholder('Sem plano')->badge()->color('gray'),
                TextColumn::make('status')->label('Situação')->badge(),
                TextColumn::make('usuarios_count')->label('Usuários')->counts('usuarios'),
                TextColumn::make('teste_ate')->label('Teste até')->date('d/m/Y')->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label('Cliente desde')->date('d/m/Y')->timezone(Fuso::nome())->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(StatusConta::class)->multiple(),
                SelectFilter::make('plano_id')->label('Plano')->relationship('plano', 'nome'),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (Conta $r) => static::getUrl('edit', ['record' => $r]))
            ->recordActions([
                Action::make('suspender')->label('Suspender')->icon(Heroicon::OutlinedPause)->color('warning')
                    ->visible(fn (Conta $r) => $r->permiteAcesso())
                    ->requiresConfirmation()
                    ->modalDescription('A clínica deixa de conseguir entrar até ser reativada. Nenhum dado é apagado.')
                    ->action(function (Conta $r): void {
                        $r->suspender();
                        Notification::make()->title('Clínica suspensa')->warning()->send();
                    }),
                Action::make('reativar')->label('Reativar')->icon(Heroicon::OutlinedPlay)->color('success')
                    ->visible(fn (Conta $r) => ! $r->permiteAcesso())
                    ->action(function (Conta $r): void {
                        $r->reativar();
                        Notification::make()->title('Clínica reativada')->success()->send();
                    }),
                EditAction::make()->label('Editar')->iconButton(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClinicas::route('/'),
            'create' => CreateClinica::route('/novo'),
            'edit' => EditClinica::route('/{record}/editar'),
        ];
    }
}
