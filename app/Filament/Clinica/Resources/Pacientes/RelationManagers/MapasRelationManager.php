<?php

namespace App\Filament\Clinica\Resources\Pacientes\RelationManagers;

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Filament\Clinica\Resources\Aplicacao\MapaAplicacaoResource;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Aba "Mapas": aplicações marcadas no rosto, com PDF e atalho para repetir o último. */
class MapasRelationManager extends RelationManager
{
    protected static string $relationship = 'mapas';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedMapPin;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Mapas';
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->mapas()->count();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('aplicada_em', 'desc')
            ->columns([
                TextColumn::make('aplicada_em')->label('Data')->date('d/m/Y')->weight('semibold'),
                TextColumn::make('produto')->label('Produto')->placeholder('—'),
                TextColumn::make('lote')->label('Lote')->placeholder('—')->toggleable(),
                TextColumn::make('total_unidades')->label('Total')->formatStateUsing(fn (MapaAplicacao $record) => $record->totalFormatado()),
            ])
            ->headerActions([
                Action::make('novo')->label('Novo mapa')->icon(Heroicon::OutlinedPlusCircle)->color('accent')
                    ->url(fn () => MapaAplicacaoResource::getUrl('create', ['paciente' => $this->getOwnerRecord()->id])),
                Action::make('repetir')->label('Repetir último')->icon(Heroicon::OutlinedDocumentDuplicate)->color('gray')
                    ->visible(fn () => MapaAplicacaoResource::ultimoDoPaciente($this->getOwnerRecord()->id) !== null)
                    ->url(fn () => MapaAplicacaoResource::getUrl('create', ['paciente' => $this->getOwnerRecord()->id, 'repetir' => 1])),
            ])
            ->recordActions([
                Action::make('pdf')->label('PDF')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (MapaAplicacao $r) => route('mapas-aplicacao.pdf', $r->id), shouldOpenInNewTab: true),
                Action::make('editar')->label('Abrir')->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (MapaAplicacao $r) => MapaAplicacaoResource::getUrl('edit', ['record' => $r])),
            ])
            ->recordUrl(fn (MapaAplicacao $r) => MapaAplicacaoResource::getUrl('edit', ['record' => $r]))
            ->emptyStateHeading('Nenhum mapa ainda')
            ->emptyStateDescription('Marque os pontos de aplicação no rosto e gere o PDF.');
    }
}
