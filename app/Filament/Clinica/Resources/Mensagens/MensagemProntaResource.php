<?php

namespace App\Filament\Clinica\Resources\Mensagens;

use App\Domain\Mensagens\Models\MensagemPronta;
use App\Filament\Clinica\Resources\Mensagens\Pages\CreateMensagemPronta;
use App\Filament\Clinica\Resources\Mensagens\Pages\EditMensagemPronta;
use App\Filament\Clinica\Resources\Mensagens\Pages\ListMensagensProntas;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Mensagens prontas para o WhatsApp: a equipe escolhe uma e o WhatsApp abre com o texto. */
class MensagemProntaResource extends Resource
{
    protected static ?string $model = MensagemPronta::class;

    protected static ?string $slug = 'mensagens-prontas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 9;

    protected static ?string $modelLabel = 'mensagem pronta';

    protected static ?string $pluralModelLabel = 'mensagens prontas';

    protected static ?string $navigationLabel = 'Mensagens de WhatsApp';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Mensagem')->columnSpanFull()->columns(['default' => 1, 'md' => 3])->schema([
                TextInput::make('nome')->label('Nome')->required()->maxLength(80)->placeholder('Ex.: Confirmar consulta'),
                Select::make('tipo')->label('Tipo')->options(MensagemPronta::TIPOS)->default('livre')->required()->native(false)
                    ->helperText('Confirmação e retorno também são usadas nos lembretes.'),
                Toggle::make('ativo')->label('Ativa')->default(true)->inline(false),
                Textarea::make('texto')->label('Texto')->rows(6)->required()->maxLength(1500)->columnSpanFull()
                    ->placeholder('Ex.: Olá, {paciente}! Confirma seu horário em {data} às {hora}?'),
                View::make('filament.forms.chaves-mensagem')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nome')->label('Mensagem')->searchable()->sortable()->weight('semibold'),
                TextColumn::make('tipo')->label('Tipo')->formatStateUsing(fn (string $state) => MensagemPronta::TIPOS[$state] ?? $state),
                TextColumn::make('texto')->label('Texto')->limit(60)->toggleable(),
                IconColumn::make('ativo')->label('Ativa')->boolean(),
            ])
            ->defaultSort('nome')
            ->filters([TernaryFilter::make('ativo')->label('Situação')->placeholder('Todas')->trueLabel('Ativas')->falseLabel('Inativas')])
            ->recordUrl(fn (MensagemPronta $r) => static::getUrl('edit', ['record' => $r]))
            ->recordActions([EditAction::make()->label('Editar')->iconButton(), DeleteAction::make()->iconButton()])
            ->emptyStateHeading('Nenhuma mensagem ainda')
            ->emptyStateDescription('Cadastre textos como a confirmação de atendimento para enviar em um toque.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMensagensProntas::route('/'),
            'create' => CreateMensagemPronta::route('/novo'),
            'edit' => EditMensagemPronta::route('/{record}/editar'),
        ];
    }
}
