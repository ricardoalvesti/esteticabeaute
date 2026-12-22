<?php

namespace App\Filament\Clinica\Resources\Financeiro;

use App\Domain\Financeiro\Models\Parcela;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Filament\Clinica\Resources\Financeiro\Acoes\DispensarAction;
use App\Filament\Clinica\Resources\Financeiro\Acoes\ReceberAction;
use App\Filament\Clinica\Resources\Financeiro\Pages\ListParcelas;
use App\Support\Dinheiro;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Summarizer;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/** O que os pacientes ainda devem. Só lista e recebe; a parcela nasce na venda. */
class ParcelaResource extends Resource
{
    protected static ?string $model = Parcela::class;

    protected static ?string $slug = 'a-receber';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Financeiro';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'A receber';

    protected static ?string $modelLabel = 'parcela';

    protected static ?string $pluralModelLabel = 'parcelas a receber';

    public static function canAccess(): bool
    {
        return PermissoesFinanceiro::vende(auth()->user());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('venda.paciente'))
            ->columns([
                TextColumn::make('vencimento')->label('Vencimento')->date('d/m/Y')->sortable(),
                TextColumn::make('venda.paciente.nome')->label('Paciente')->searchable()->weight('semibold')
                    ->description(fn (Parcela $record) => "Venda {$record->venda->numero} · parcela {$record->numero}"),
                TextColumn::make('situacao')->label('Situação')->badge()->state(fn (Parcela $record) => $record->situacao()),
                TextColumn::make('valor')->label('Valor')->money('BRL')->toggleable(),
                TextColumn::make('saldo')->label('Falta receber')->state(fn (Parcela $record) => Dinheiro::formatar($record->saldo()))->weight('semibold')
                    ->summarize(Summarizer::make()->label('Total')->using(fn ($query) => Dinheiro::formatar(Dinheiro::doBanco((string) $query->sum(DB::raw(Parcela::SALDO_SQL)))))),
            ])
            ->defaultSort('vencimento')
            ->recordUrl(fn (Parcela $record) => VendaResource::getUrl('view', ['record' => $record->venda_id]))
            ->recordActions([
                ReceberAction::make(),
                Action::make('whatsapp')->label('WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('gray')
                    ->visible(fn (Parcela $record) => $record->venda->paciente?->linkWhatsapp() !== null)
                    ->url(fn (Parcela $record) => $record->venda->paciente->linkWhatsapp(), shouldOpenInNewTab: true),
                DispensarAction::make(),
            ])
            ->emptyStateHeading('Nada a receber aqui');
    }

    public static function getPages(): array
    {
        return ['index' => ListParcelas::route('/')];
    }
}
