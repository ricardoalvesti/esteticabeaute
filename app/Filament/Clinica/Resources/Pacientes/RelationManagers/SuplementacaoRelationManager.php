<?php

namespace App\Filament\Clinica\Resources\Pacientes\RelationManagers;

use App\Domain\Suplementacao\Models\IndicacaoSuplementacao;
use App\Filament\Clinica\Resources\Suplementacao\IndicacaoSuplementacaoResource;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Aba "Suplementação": indicações, com os sintomas que as motivaram e o PDF. */
class SuplementacaoRelationManager extends RelationManager
{
    protected static string $relationship = 'indicacoes';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedSparkles;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Suplementação';
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->indicacoes()->count();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['sintomas', 'profissional'])->withCount('itens'))
            ->defaultSort('indicada_em', 'desc')
            ->columns([
                TextColumn::make('indicada_em')->label('Data')->date('d/m/Y')->weight('semibold'),
                TextColumn::make('sintomas.nome')->label('Sintomas')->badge()->color('accent')->limitList(4)->placeholder('—'),
                TextColumn::make('itens_count')->label('Suplementos')->badge()->color('gray'),
                TextColumn::make('profissional.name')->label('Profissional')->placeholder('—')->toggleable(),
            ])
            ->headerActions([
                Action::make('nova')->label('Indicar suplementação')->icon(Heroicon::OutlinedPlusCircle)->color('accent')
                    ->url(fn () => IndicacaoSuplementacaoResource::getUrl('create', ['paciente' => $this->getOwnerRecord()->id])),
            ])
            ->recordActions([
                Action::make('pdf')->label('PDF')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (IndicacaoSuplementacao $r) => route('suplementacao.pdf', $r->id), shouldOpenInNewTab: true),
                Action::make('abrir')->label('Abrir')->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (IndicacaoSuplementacao $r) => IndicacaoSuplementacaoResource::getUrl('edit', ['record' => $r])),
            ])
            ->recordUrl(fn (IndicacaoSuplementacao $r) => IndicacaoSuplementacaoResource::getUrl('edit', ['record' => $r]))
            ->emptyStateHeading('Nenhuma indicação ainda')
            ->emptyStateDescription('Marque os sintomas e o sistema sugere os suplementos.');
    }
}
