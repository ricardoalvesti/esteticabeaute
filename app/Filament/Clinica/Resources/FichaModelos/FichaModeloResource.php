<?php

namespace App\Filament\Clinica\Resources\FichaModelos;

use App\Domain\Aplicacao\RostoAnatomico;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Fichas\TipoPlano;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Resources\FichaModelos\Pages\CreateFichaModelo;
use App\Filament\Clinica\Resources\FichaModelos\Pages\EditFichaModelo;
use App\Filament\Clinica\Resources\FichaModelos\Pages\ListFichaModelos;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Modelos de ficha: o administrador ajusta perguntas, plano e textos. Não se exclui, só se desativa. */
class FichaModeloResource extends Resource
{
    protected static ?string $model = FichaModelo::class;

    protected static ?string $slug = 'modelos-de-ficha';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'modelo de ficha';

    protected static ?string $pluralModelLabel = 'modelos de ficha';

    protected static ?string $navigationLabel = 'Modelos de ficha';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->ehAdmin();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Modelo')->columnSpanFull()->columns(['default' => 1, 'md' => 2])->schema([
                TextInput::make('nome')->label('Nome')->required()->maxLength(120),
                Toggle::make('ativo')->label('Ativo (aparece em "Nova ficha")')->default(true)->inline(false),
            ]),
            Tabs::make('Conteúdo')->columnSpanFull()->tabs([
                Tab::make('Perguntas')->schema([
                    Repeater::make('perguntas')->hiddenLabel()->addActionLabel('Adicionar pergunta')->reorderableWithButtons()
                        ->columns(['default' => 1, 'md' => 4])
                        ->schema([
                            Hidden::make('id'),
                            Hidden::make('origem'),
                            TextInput::make('texto')->label('Pergunta')->required()->maxLength(200)->columnSpan(['md' => 2]),
                            Select::make('tipo')->label('Resposta')->options(['sim_nao' => 'Sim / Não / Não sei', 'texto' => 'Texto'])->default('sim_nao')->required()->native(false)->live(),
                            Toggle::make('alerta')->label('Alerta se "Sim"')->inline(false)->visible(fn (Get $get) => $get('tipo') !== 'texto'),
                        ]),
                ]),
                Tab::make('Plano de tratamento')->schema([
                    Select::make('tipo_plano')->label('Como registrar a aplicação')->options(TipoPlano::class)->default(TipoPlano::Nenhum)->required()->native(false)->live(),
                    Select::make('conjunto_regioes')->label('Regiões do rosto')->options(RostoAnatomico::CONJUNTOS)->default('padrao')->required()->native(false),
                    TextInput::make('sessoes_padrao')->label('Quantidade de sessões')->numeric()->minValue(1)->maxValue(20)->default(3)->required(),
                    TagsInput::make('produtos')->label('Produtos usados')->placeholder('Digite e tecle Enter'),
                    Repeater::make('opcoes')->label('Substâncias para escolher no termo (opcional)')->addActionLabel('Adicionar substância')->defaultItems(0)
                        ->schema([
                            TextInput::make('nome')->label('Nome')->required()->maxLength(120),
                            Textarea::make('descricao')->label('Frase que entra no termo')->rows(2)->maxLength(500),
                        ]),
                ]),
                Tab::make('Termos')->schema([
                    Textarea::make('termo_paciente')->label('Termo do paciente')->rows(14)->required()
                        ->helperText('Use {opcao_descricao} onde deve entrar a frase da substância escolhida.'),
                    Textarea::make('termo_produto')->label('Frase sobre o produto mostrado')->rows(3)
                        ->helperText('Só aparece quando lote e validade são informados antes da assinatura.'),
                    Textarea::make('termo_imagem')->label('Autorização de imagem (aceite opcional)')->rows(3),
                    Textarea::make('termo_profissional')->label('Declaração do profissional')->rows(4)->required()
                        ->helperText('{procedimento} vira o nome do modelo.'),
                    Textarea::make('termo_revogacao')->label('Revogação')->rows(4)->required()
                        ->helperText('{data_assinatura} vira o dia em que o paciente assinou.'),
                ]),
                Tab::make('Procedimentos ligados')->schema([
                    CheckboxList::make('procedimentos_ids')->label('Ao criar a ficha por um atendimento destes procedimentos, este modelo já vem marcado')
                        ->options(fn () => Procedimento::query()->orderBy('nome')->pluck('nome', 'id'))->columns(['default' => 1, 'md' => 2]),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')->label('Modelo')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('tipo_plano')->label('Plano'),
                TextColumn::make('versao')->label('Versão'),
                IconColumn::make('ativo')->label('Ativo')->boolean(),
            ])
            ->defaultSort('nome')
            ->recordUrl(fn (FichaModelo $r) => static::getUrl('edit', ['record' => $r]))
            ->recordActions([
                EditAction::make()->label('Editar'),
                Action::make('copiar')->label('Copiar')->icon(Heroicon::OutlinedDocumentDuplicate)->color('gray')
                    ->action(function (FichaModelo $record): void {
                        $copia = $record->replicate(['chave', 'versao']);
                        $copia->nome = mb_substr($record->nome, 0, 110).' (cópia)';
                        $copia->versao = 1;
                        $copia->save();

                        Notification::make()->title('Modelo copiado')->success()->send();
                    }),
            ]);
    }

    /** Liga ao modelo exatamente os procedimentos marcados (sempre dentro da clínica ativa). */
    public static function ligarProcedimentos(FichaModelo $modelo, array $ids): void
    {
        Procedimento::query()->where('ficha_modelo_id', $modelo->id)->whereNotIn('id', $ids)->update(['ficha_modelo_id' => null]);
        Procedimento::query()->whereIn('id', $ids)->update(['ficha_modelo_id' => $modelo->id]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFichaModelos::route('/'),
            'create' => CreateFichaModelo::route('/novo'),
            'edit' => EditFichaModelo::route('/{record}/editar'),
        ];
    }
}
