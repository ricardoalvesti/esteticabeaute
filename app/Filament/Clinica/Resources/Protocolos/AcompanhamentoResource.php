<?php

namespace App\Filament\Clinica\Resources\Protocolos;

use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Protocolos\Models\Acompanhamento;
use App\Domain\Protocolos\Models\Protocolo;
use App\Domain\Protocolos\StatusAcompanhamento;
use App\Filament\Clinica\Resources\Protocolos\Pages\CreateAcompanhamento;
use App\Filament\Clinica\Resources\Protocolos\Pages\ListAcompanhamentos;
use App\Filament\Clinica\Resources\Protocolos\Pages\ViewAcompanhamento;
use App\Filament\Clinica\Resources\Protocolos\RelationManagers\SessoesRelationManager;
use App\Models\User;
use App\Support\Fuso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class AcompanhamentoResource extends Resource
{
    protected static ?string $model = Acompanhamento::class;

    protected static ?string $slug = 'acompanhamentos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Atendimento';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'protocolo em andamento';

    protected static ?string $pluralModelLabel = 'protocolos dos pacientes';

    protected static ?string $navigationLabel = 'Protocolos dos pacientes';

    /** Campos de início, compartilhados com a ação rápida do paciente. */
    public static function camposInicio(bool $comPaciente = true): array
    {
        return array_values(array_filter([
            $comPaciente ? Select::make('paciente_id')->label('Paciente')
                ->options(fn () => Paciente::query()->orderBy('nome')->pluck('nome', 'id'))
                ->searchable()->required()->default(fn () => request()->query('paciente')) : null,
            Select::make('protocolo_id')->label('Protocolo')
                ->options(fn () => Protocolo::query()->where('ativo', true)->has('etapas')->orderBy('nome')->pluck('nome', 'id'))
                ->searchable()->required()
                ->helperText('A agenda de todas as etapas é criada ao salvar. Cadastre protocolos em Cadastros → Protocolos.'),
            DateTimePicker::make('iniciado_em')->label('Início (data e hora da 1ª etapa)')
                ->seconds(false)->native(false)->displayFormat('d/m/Y H:i')
                ->default(fn () => Fuso::agora()->addDay()->setTime(9, 0))->required(),
            Textarea::make('observacoes')->label('Observações')->rows(2),
        ]));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Protocolo do paciente')
                ->icon(Heroicon::OutlinedQueueList)->columnSpanFull()
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    ...static::camposInicio(),
                    Select::make('profissional_id')->label('Profissional responsável')
                        ->options(fn () => User::query()->where('conta_id', auth()->user()->conta_id)->where('ativo', true)->orderBy('name')->pluck('name', 'id'))
                        ->default(fn () => auth()->id())->searchable(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('paciente.nome')->label('Paciente')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('protocolo.nome')->label('Protocolo')->searchable(),
                TextColumn::make('iniciado_em')->label('Início')->date('d/m/Y')->sortable(),
                TextColumn::make('progresso')->label('Sessões')->badge()->color('gray')
                    ->state(function (Acompanhamento $r) {
                        $p = $r->progresso();

                        return "{$p['feitas']} de {$p['total']}";
                    }),
                TextColumn::make('status')->label('Situação')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(StatusAcompanhamento::class)->default(StatusAcompanhamento::Ativo->value),
            ])
            ->defaultSort('iniciado_em', 'desc')
            ->recordUrl(fn (Acompanhamento $r) => static::getUrl('view', ['record' => $r]))
            ->emptyStateHeading('Nenhum protocolo em andamento')
            ->emptyStateDescription('Inicie um protocolo para um paciente: toda a agenda é criada de uma vez.')
            ->recordActions([
                ViewAction::make()->label('Ver sessões')->icon(Heroicon::OutlinedCalendarDays),
                Action::make('cancelar')
                    ->label('Cancelar')->icon(Heroicon::OutlinedXCircle)->color('danger')->iconButton()
                    ->visible(fn (Acompanhamento $r) => $r->status === StatusAcompanhamento::Ativo)
                    ->requiresConfirmation()
                    ->modalHeading('Cancelar este protocolo?')
                    ->modalDescription('As sessões ainda agendadas serão canceladas. O que já foi realizado continua no histórico.')
                    ->action(function (Acompanhamento $r): void {
                        $r->cancelar();
                        Notification::make()->title('Protocolo cancelado')->success()->send();
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [SessoesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAcompanhamentos::route('/'),
            'create' => CreateAcompanhamento::route('/novo'),
            'view' => ViewAcompanhamento::route('/{record}'),
        ];
    }
}
