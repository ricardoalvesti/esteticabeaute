<?php

namespace App\Filament\Clinica\Resources\Atendimentos;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Planos\LimitesDoPlano;
use App\Support\Fuso;
use Filament\Support\Exceptions\Halt;
use App\Filament\Clinica\Resources\Atendimentos\Pages\CreateAtendimento;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use App\Filament\Clinica\Resources\Financeiro\Acoes\CobrarNotificacao;
use App\Filament\Clinica\Resources\Financeiro\VendaResource;
use App\Filament\Clinica\Resources\Pacientes\PacienteResource;
use App\Filament\Clinica\Resources\Atendimentos\Pages\EditAtendimento;
use App\Filament\Clinica\Resources\Atendimentos\Pages\ListAtendimentos;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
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

class AtendimentoResource extends Resource
{
    protected static ?string $model = Atendimento::class;
    protected static ?string $slug = 'atendimentos';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Atendimento';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Lista de atendimentos';

    protected static ?string $modelLabel = 'atendimento';

    protected static ?string $pluralModelLabel = 'atendimentos';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Atendimento')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    // Paciente novo sem sair da tela: nome e WhatsApp bastam.
                    Select::make('paciente_id')
                        ->label('Paciente')
                        ->relationship('paciente', 'nome')
                        ->default(fn () => request()->query('paciente'))
                        ->searchable()
                        ->preload()
                        ->required()
                        ->autofocus()
                        ->createOptionForm([
                            TextInput::make('nome')->label('Nome completo')->required()->maxLength(150),
                            TextInput::make('telefone')->label('WhatsApp')->tel()->mask(\App\Support\Mascaras::telefone()),
                        ])
                        ->createOptionUsing(function (array $data) {
                            $conta = auth()->user()->conta->loadMissing('plano');

                            if (LimitesDoPlano::pacientesEsgotado($conta)) {
                                Notification::make()->title('Limite de pacientes do plano atingido')->body(LimitesDoPlano::mensagemPacientes($conta))->danger()->persistent()->send();

                                throw new Halt;
                            }

                            return Paciente::create($data)->getKey();
                        })
                        ->columnSpanFull(),
                    Select::make('procedimento_id')
                        ->label('Procedimento')
                        ->relationship('procedimento', 'nome', fn ($query) => $query->where('ativo', true))
                        ->searchable()
                        ->preload(),
                    Select::make('profissional_id')
                        ->label('Profissional')
                        ->options(fn () => User::query()->where('conta_id', auth()->user()->conta_id)->where('ativo', true)->orderBy('name')->pluck('name', 'id'))
                        ->default(fn () => auth()->id())
                        ->searchable(),
                    DateTimePicker::make('data_hora')
                        ->label('Data e hora')
                        ->seconds(false)
                        ->native(false)
                        ->displayFormat('d/m/Y H:i')
                        ->default(fn () => Fuso::agora()->addHour()->startOfHour())
                        ->required(),
                    Select::make('status')
                        ->label('Situação')
                        ->options(StatusAtendimento::class)
                        ->default(StatusAtendimento::Agendado)
                        ->required()
                        ->native(false),
                    Textarea::make('observacoes')->label('Observações')->rows(3)->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['vendaAtiva', 'sessao']))
            ->columns([
                TextColumn::make('data_hora')->label('Quando')->dateTime('d/m/Y H:i')->sortable()->weight('semibold'),
                TextColumn::make('paciente.nome')->label('Paciente')->searchable()->sortable(),
                TextColumn::make('procedimento.nome')->label('Procedimento')->placeholder('—')->toggleable()
                    ->description(fn (Atendimento $r) => $r->etapa ? 'Protocolo · '.$r->etapa : null),
                TextColumn::make('profissional.name')->label('Profissional')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')->label('Situação')->badge(),
                TextColumn::make('confirmacao')->label('Paciente')->badge()
                    ->state(fn (Atendimento $r) => $r->remarcacao_pedida_em ? 'Pediu outro horário' : ($r->confirmado_em ? 'Confirmou' : null))
                    ->color(fn ($state) => $state === 'Confirmou' ? 'success' : 'warning')
                    ->icon(fn ($state) => $state === 'Confirmou' ? 'heroicon-o-check-circle' : 'heroicon-o-arrow-path')
                    ->tooltip(fn (Atendimento $r) => $r->remarcacao_motivo)
                    ->placeholder('—'),
                TextColumn::make('retorno_previsto_em')->label('Retorno previsto')->date('d/m/Y')->placeholder('—')->sortable()
                    ->tooltip('Calculado a partir do intervalo de manutenção do procedimento.'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(StatusAtendimento::class)->multiple(),
                SelectFilter::make('profissional_id')->label('Profissional')
                    ->options(fn () => User::query()->where('conta_id', auth()->user()->conta_id)->orderBy('name')->pluck('name', 'id')),
            ])
            ->defaultSort('data_hora', 'desc')
            ->recordUrl(null)
            ->recordActions([
                // Situação em um toque, sem abrir formulário.
                Action::make('realizado')
                    ->label('Realizado')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (Atendimento $r) => $r->status === StatusAtendimento::Agendado)
                    ->action(function (Atendimento $record): void {
                        $record->update(['status' => StatusAtendimento::Realizado]);

                        $aviso = Notification::make()
                            ->title('Atendimento realizado')
                            ->body($record->retorno_previsto_em ? 'Retorno previsto para '.$record->retorno_previsto_em->format('d/m/Y').'.' : null)
                            ->success();

                        CobrarNotificacao::em($aviso, $record)->send();
                    }),
                Action::make('cobrar')->label('Cobrar')->icon(Heroicon::OutlinedBanknotes)->color('success')
                    ->visible(fn (Atendimento $r) => $r->status === StatusAtendimento::Realizado && ! $r->vendaAtiva && ! $r->sessao && PermissoesFinanceiro::vende(auth()->user()))
                    ->url(fn (Atendimento $r) => VendaResource::urlCobrar($r)),
                Action::make('pacote')->label('Pacote')->icon(Heroicon::OutlinedGift)->color('gray')->tooltip('Usou uma sessão do pacote')
                    ->visible(fn (Atendimento $r) => $r->sessao !== null && ! $r->vendaAtiva && PermissoesFinanceiro::vende(auth()->user()))
                    ->url(fn (Atendimento $r) => PacienteResource::urlPacotes($r->paciente))
                    ->disabled(fn (Atendimento $r) => (bool) $r->paciente?->trashed()),
                Action::make('cobrado')->label('Cobrado')->icon(Heroicon::OutlinedCheckBadge)->color('gray')
                    ->visible(fn (Atendimento $r) => $r->vendaAtiva !== null && PermissoesFinanceiro::vende(auth()->user()))
                    ->url(fn (Atendimento $r) => $r->vendaAtiva ? VendaResource::getUrl('view', ['record' => $r->vendaAtiva]) : null),
                ActionGroup::make([
                    Action::make('ficha')->label(fn (Atendimento $r) => FichaResource::fichaDoAtendimento($r->id) ? 'Continuar ficha de anamnese' : 'Iniciar ficha de anamnese')->icon(Heroicon::OutlinedClipboardDocumentCheck)
                        ->visible(fn () => FichaResource::canAccess())
                        ->url(fn (Atendimento $r) => FichaResource::urlDoAtendimento($r->id)),
                    Action::make('faltou')->label('Paciente faltou')->icon(Heroicon::OutlinedExclamationCircle)->color('warning')
                        ->visible(fn (Atendimento $r) => $r->status === StatusAtendimento::Agendado)
                        ->action(fn (Atendimento $r) => $r->update(['status' => StatusAtendimento::Faltou])),
                    Action::make('cancelar')->label('Cancelar')->icon(Heroicon::OutlinedXCircle)->color('gray')
                        ->visible(fn (Atendimento $r) => $r->status === StatusAtendimento::Agendado)
                        ->requiresConfirmation()
                        ->action(fn (Atendimento $r) => $r->update(['status' => StatusAtendimento::Cancelado])),
                    EditAction::make()->label('Editar'),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAtendimentos::route('/'),
            'create' => CreateAtendimento::route('/novo'),
            'edit' => EditAtendimento::route('/{record}/editar'),
        ];
    }
}
