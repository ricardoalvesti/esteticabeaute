<?php

namespace App\Filament\Clinica\Resources\Pacientes;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Resources\Pacientes\Pages\CreatePaciente;
use App\Filament\Clinica\Resources\Pacientes\Pages\EditPaciente;
use App\Filament\Clinica\Resources\Pacientes\Pages\ListPacientes;
use App\Filament\Clinica\Resources\Pacientes\Pages\ViewPaciente;
use App\Support\Fuso;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\ImageColumn;
use App\Rules\CpfValido;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class PacienteResource extends Resource
{
    protected static ?string $model = Paciente::class;
    protected static ?string $slug = 'pacientes';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Atendimento';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'paciente';

    protected static ?string $pluralModelLabel = 'pacientes';

    protected static ?string $recordTitleAttribute = 'nome';

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['nome', 'cpf', 'telefone', 'email'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            // A foto precisa de um paciente já salvo (a rota guarda o arquivo na ficha): aparece só na edição.
            \Filament\Schemas\Components\View::make('components.foto-paciente-campo')->visibleOn('edit'),
            Section::make('Dados do paciente')
                ->icon(Heroicon::OutlinedUser)
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    TextInput::make('nome')
                        ->label('Nome completo')
                        ->required()
                        ->maxLength(150)
                        ->autofocus()
                        ->columnSpanFull(),
                    TextInput::make('telefone')
                        ->label('WhatsApp / telefone')
                        ->tel()
                        ->mask(\App\Support\Mascaras::telefone())
                        ->placeholder('(85) 99999-9999')
                        ->helperText('Usado para lembretes e envio de orientações.'),
                    DatePicker::make('data_nascimento')
                        ->label('Data de nascimento')
                        ->live()
                        ->helperText(fn (Get $get) => ($idade = (new Paciente(['data_nascimento' => $get('data_nascimento') ?: null]))->idadeTexto()) ? 'Idade: '.$idade : null)
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->maxDate(fn () => Fuso::hoje()),
                    ToggleButtons::make('sexo')
                        ->label('Sexo')
                        ->options(Paciente::SEXOS)
                        ->inline()
                        ->helperText('Define o rosto do mapa de aplicação.'),
                    TextInput::make('cpf')
                        ->label('CPF')
                        ->mask('999.999.999-99')
                        ->placeholder('000.000.000-00')
                        ->rules([new CpfValido])
                        ->unique(
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule) => $rule->where('conta_id', app(\App\Domain\Contas\ContaAtual::class)->id()),
                            table: 'pacientes',
                        ),
                    TextInput::make('email')
                        ->label('E-mail')
                        ->email()
                        ->maxLength(150),
                ]),
            Section::make('Saúde')
                ->description('O que a equipe precisa saber antes de qualquer procedimento.')
                ->icon(Heroicon::OutlinedHeart)
                ->columns(['default' => 1, 'md' => 2])
                ->schema([
                    Textarea::make('alergias')->label('Alergias')->rows(3)->placeholder('Ex.: dipirona, látex, lidocaína'),
                    Textarea::make('medicamentos')->label('Medicamentos em uso')->rows(3),
                    Textarea::make('observacoes')->label('Observações')->rows(3)->columnSpanFull(),
                ]),
            Section::make('Privacidade')
                ->icon(Heroicon::OutlinedShieldCheck)
                ->schema([
                    Toggle::make('aceite_lgpd_em')
                        ->label('O paciente autorizou o uso dos seus dados (LGPD)')
                        ->helperText('Marque depois de explicar ao paciente como os dados são usados.')
                        ->afterStateHydrated(fn (Toggle $component, $state) => $component->state(filled($state)))
                        ->dehydrateStateUsing(fn ($state, ?Paciente $record) => $state ? ($record?->aceite_lgpd_em ?? now()) : null),
                    Toggle::make('aceita_lembretes')
                        ->label('Aceita receber lembretes (e-mail e WhatsApp)')
                        ->helperText('Desmarque se o paciente pediu para não receber avisos. Lembretes só saem para quem autorizou os dados.')
                        ->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('avatar')
                    ->label('')
                    ->state(fn (Paciente $r) => $r->avatarUrl())
                    ->circular()
                    ->imageSize(44)
                    ->checkFileExistence(false),
                TextColumn::make('nome')
                    ->label('Paciente')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold')
                    ->description(fn (Paciente $r) => $r->idadeTexto()),
                TextColumn::make('telefone')
                    ->label('WhatsApp')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->iconColor('success')
                    ->url(fn (Paciente $r) => $r->linkWhatsapp(), shouldOpenInNewTab: true)
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('atendimentos_max_data_hora')
                    ->label('Último atendimento')
                    ->max('atendimentos', 'data_hora')
                    ->dateTime('d/m/Y')
                    ->placeholder('Nenhum ainda')
                    ->sortable(),
                IconColumn::make('ativo')->label('Ativo')->boolean()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('ativo')->label('Situação')->placeholder('Todos')->trueLabel('Ativos')->falseLabel('Inativos')->default(true),
            ])
            ->defaultSort('nome')
            ->searchPlaceholder('Buscar por nome, CPF ou telefone')
            ->emptyStateHeading('Nenhum paciente ainda')
            ->emptyStateDescription('Cadastre o primeiro paciente em poucos segundos.')
            ->recordUrl(fn (Paciente $r) => static::getUrl('view', ['record' => $r]))
            ->recordActions(static::acoesDeLinha());
    }

    /**
     * Ações do paciente, usadas na linha da lista e no topo da ficha.
     *
     * @return list<Action|\Filament\Actions\ActionGroup>
     */
    public static function acoesDeLinha(): array
    {
        return [
                // Um toque para agendar: o paciente já vem escolhido.
                Action::make('novoAtendimento')
                    ->label('Atender')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->color('accent')
                    ->modalHeading(fn (Paciente $r) => 'Novo atendimento · '.$r->nome)
                    ->modalSubmitActionLabel('Salvar atendimento')
                    ->schema([
                        Select::make('procedimento_id')
                            ->label('Procedimento')
                            ->options(fn () => Procedimento::query()->where('ativo', true)->orderBy('nome')->pluck('nome', 'id'))
                            ->searchable(),
                        DateTimePicker::make('data_hora')
                            ->label('Data e hora')
                            ->seconds(false)
                            ->native(false)
                            ->displayFormat('d/m/Y H:i')
                            ->default(fn () => Fuso::agora()->addHour()->startOfHour())
                            ->required(),
                        Textarea::make('observacoes')->label('Observações')->rows(2),
                    ])
                    ->action(function (Paciente $record, array $data): void {
                        Atendimento::create($data + [
                            'paciente_id' => $record->id,
                            'profissional_id' => auth()->id(),
                        ]);

                        Notification::make()->title('Atendimento salvo')->success()->send();
                    }),
                \Filament\Actions\ActionGroup::make([
                    Action::make('solicitarExames')
                        ->label('Solicitar exames')
                        ->icon(Heroicon::OutlinedClipboardDocumentList)
                        ->url(fn (Paciente $r) => \App\Filament\Clinica\Resources\Exames\SolicitacaoExameResource::getUrl('create', ['paciente' => $r->id])),
                    Action::make('portal')
                        ->label('Link do portal do paciente')
                        ->icon(Heroicon::OutlinedLink)
                        ->modalHeading(fn (Paciente $r) => 'Portal do paciente · '.$r->nome)
                        ->modalDescription('Gera um link pessoal e seguro. O paciente confirma horários e envia exames sem precisar de senha. Um novo link cancela o anterior.')
                        ->modalSubmitActionLabel('Gerar link')
                        ->schema([
                            Select::make('dias')->label('O link vale por')
                                ->options([7 => '7 dias', 15 => '15 dias', 30 => '30 dias', 60 => '60 dias'])
                                ->default(30)->required()->native(false),
                        ])
                        ->action(function (Paciente $record, array $data): void {
                            if ($record->aceite_lgpd_em === null) {
                                Notification::make()->title('Falta a autorização de dados (LGPD)')
                                    ->body('Marque a autorização na ficha do paciente antes de gerar o link.')->danger()->send();

                                return;
                            }

                            ['token' => $token] = \App\Domain\Portal\Models\PortalAcesso::emitir($record, (int) $data['dias'], auth()->id());
                            $url = \App\Domain\Portal\Models\PortalAcesso::url($token);
                            $texto = 'Olá, '.str($record->nome)->before(' ').'! Este é o seu link pessoal para confirmar horários e enviar exames: '.$url;

                            Notification::make()
                                ->title('Link gerado')
                                ->body($url."\n\nGuarde com cuidado: este link dá acesso à área do paciente e não será mostrado de novo.")
                                ->success()->persistent()
                                ->actions(array_filter([
                                    $record->linkWhatsapp()
                                        ? Action::make('whatsapp')->label('Enviar no WhatsApp')->button()->color('success')
                                            ->url($record->linkWhatsapp().'?text='.rawurlencode($texto), shouldOpenInNewTab: true)
                                        : null,
                                    Action::make('abrir')->label('Abrir o link')->url($url, shouldOpenInNewTab: true),
                                ]))
                                ->send();
                        }),
                    Action::make('revogarPortal')
                        ->label('Revogar acesso ao portal')
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->color('danger')
                        ->visible(fn (Paciente $r) => \App\Domain\Portal\Models\PortalAcesso::query()
                            ->where('paciente_id', $r->id)->whereNull('revogado_em')->where('expira_em', '>', now())->exists())
                        ->requiresConfirmation()
                        ->modalDescription('O link atual deixa de funcionar na hora.')
                        ->action(function (Paciente $record): void {
                            \App\Domain\Portal\Models\PortalAcesso::query()->where('paciente_id', $record->id)
                                ->whereNull('revogado_em')->update(['revogado_em' => now()]);

                            Notification::make()->title('Acesso revogado')->success()->send();
                        }),
                    Action::make('iniciarProtocolo')
                        ->label('Iniciar protocolo')
                        ->icon(Heroicon::OutlinedQueueList)
                        ->modalHeading(fn (Paciente $r) => 'Iniciar protocolo · '.$r->nome)
                        ->modalSubmitActionLabel('Iniciar e criar agenda')
                        ->schema(\App\Filament\Clinica\Resources\Protocolos\AcompanhamentoResource::camposInicio(false))
                        ->action(function (Paciente $record, array $data): void {
                            \App\Domain\Protocolos\Models\Acompanhamento::iniciar(
                                $record,
                                \App\Domain\Protocolos\Models\Protocolo::findOrFail($data['protocolo_id']),
                                \Illuminate\Support\Carbon::parse($data['iniciado_em']),
                                auth()->id(),
                                $data['observacoes'] ?? null,
                            );

                            Notification::make()->title('Protocolo iniciado')->body('A agenda das etapas foi criada.')->success()->send();
                        }),
                    Action::make('suplementacao')
                        ->label('Indicar suplementação')
                        ->icon(Heroicon::OutlinedSparkles)
                        ->url(fn (Paciente $r) => \App\Filament\Clinica\Resources\Suplementacao\IndicacaoSuplementacaoResource::getUrl('create', ['paciente' => $r->id])),
                    Action::make('mapaAplicacao')
                        ->label('Novo mapa de aplicação')
                        ->icon(Heroicon::OutlinedMapPin)
                        ->url(fn (Paciente $r) => \App\Filament\Clinica\Resources\Aplicacao\MapaAplicacaoResource::getUrl('create', ['paciente' => $r->id])),
                    Action::make('repetirMapa')
                        ->label('Repetir último mapa')
                        ->icon(Heroicon::OutlinedDocumentDuplicate)
                        ->visible(fn (Paciente $r) => \App\Domain\Aplicacao\Models\MapaAplicacao::where('paciente_id', $r->id)->exists())
                        ->url(fn (Paciente $r) => \App\Filament\Clinica\Resources\Aplicacao\MapaAplicacaoResource::getUrl('create', ['paciente' => $r->id, 'repetir' => 1])),
                    Action::make('anexarExame')
                        ->label('Anexar resultado de exame')
                        ->icon(Heroicon::OutlinedPaperClip)
                        ->url(fn (Paciente $r) => \App\Filament\Clinica\Resources\Exames\ResultadoExameResource::getUrl('create', ['paciente' => $r->id])),
                    EditAction::make()->label('Editar'),
                ]),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPacientes::route('/'),
            'create' => CreatePaciente::route('/novo'),
            'view' => ViewPaciente::route('/{record}'),
            'edit' => EditPaciente::route('/{record}/editar'),
        ];
    }

    /** A ficha do paciente já na aba Pacotes. Paciente excluído não tem ficha para abrir. */
    public static function urlPacotes(?Paciente $paciente): ?string
    {
        return $paciente && ! $paciente->trashed() ? static::getUrl('view', ['record' => $paciente->id, 'relation' => 'pacotes']) : null;
    }

    /** Abas da ficha: o que o paciente já tem, sem sair da página dele. */
    public static function getRelations(): array
    {
        return [
            RelationManagers\AtendimentosRelationManager::class,
            RelationManagers\FichasRelationManager::class,
            RelationManagers\ExamesRelationManager::class,
            RelationManagers\ProtocolosRelationManager::class,
            RelationManagers\MapasRelationManager::class,
            RelationManagers\SuplementacaoRelationManager::class,
            RelationManagers\VendasRelationManager::class,
            'pacotes' => RelationManagers\PacotesRelationManager::class, // a chave vai no link ?relation=pacotes
        ];
    }

    /** Aba "Dados" da ficha (somente leitura; editar leva ao formulário). */
    public static function infolist(\Filament\Schemas\Schema $schema): \Filament\Schemas\Schema
    {
        return $schema->columns(1)->components([
            \Filament\Schemas\Components\Grid::make(['default' => 1, 'xl' => 2])->schema([
                Section::make('Contato')->icon(Heroicon::OutlinedUser)->columns(['default' => 1, 'sm' => 2])->schema([
                    TextEntry::make('telefone')->label('WhatsApp / telefone')->placeholder('—'),
                    TextEntry::make('email')->label('E-mail')->placeholder('—'),
                    TextEntry::make('data_nascimento')->label('Nascimento')->date('d/m/Y')->placeholder('—'),
                    TextEntry::make('idade')->label('Idade')->state(fn (Paciente $r) => $r->idadeTexto())->placeholder('—'),
                    TextEntry::make('sexo')->label('Sexo')->formatStateUsing(fn (?string $state) => Paciente::SEXOS[$state] ?? null)->placeholder('—'),
                    TextEntry::make('cpf')->label('CPF')->placeholder('—'),
                ]),
                Section::make('Saúde')->icon(Heroicon::OutlinedHeart)->columns(['default' => 1, 'sm' => 2])->schema([
                    TextEntry::make('alergias')->label('Alergias')->placeholder('Nenhuma informada')->color('danger'),
                    TextEntry::make('medicamentos')->label('Medicamentos em uso')->placeholder('Nenhum informado'),
                    TextEntry::make('observacoes')->label('Observações')->placeholder('—')->columnSpanFull(),
                ]),
            ]),
            Section::make('Privacidade')->icon(Heroicon::OutlinedShieldCheck)->columns(['default' => 1, 'sm' => 3])->schema([
                TextEntry::make('aceite_lgpd_em')->label('Autorizou o uso dos dados (LGPD)')->dateTime('d/m/Y')->timezone(Fuso::nome())->placeholder('Ainda não')
                    ->badge()->color(fn ($state) => $state ? 'success' : 'warning'),
                TextEntry::make('foto_autorizada_em')->label('Autorizou o uso da foto')->dateTime('d/m/Y')->timezone(Fuso::nome())->placeholder('Sem foto')
                    ->badge()->color(fn ($state) => $state ? 'success' : 'gray'),
                TextEntry::make('aceita_lembretes')->label('Aceita lembretes')->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Sim' : 'Não')->color(fn ($state) => $state ? 'success' : 'gray'),
            ]),
        ]);
    }
}
