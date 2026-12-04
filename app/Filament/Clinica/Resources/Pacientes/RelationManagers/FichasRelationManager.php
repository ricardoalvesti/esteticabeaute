<?php

namespace App\Filament\Clinica\Resources\Pacientes\RelationManagers;

use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\PermissoesFicha;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use App\Support\Fuso;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Aba "Fichas": anamneses e termos do paciente. */
class FichasRelationManager extends RelationManager
{
    protected static string $relationship = 'fichas';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedClipboardDocumentCheck;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Fichas';
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->fichas()->count();
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return PermissoesFicha::atende(auth()->user());
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Data')->date('d/m/Y')->timezone(Fuso::nome())->weight('semibold'),
                TextColumn::make('nome')->label('Ficha')->state(fn (Ficha $r) => $r->nome()),
                TextColumn::make('status')->label('Situação')->badge(),
                TextColumn::make('qtd_alertas')->label('Alertas')->badge()->color('danger')
                    ->state(fn (Ficha $r) => count($r->alertas ?? []) ?: null)->placeholder('—'),
            ])
            ->headerActions([
                Action::make('nova')->label('Nova ficha')->icon(Heroicon::OutlinedPlusCircle)->color('accent')
                    ->url(fn () => FichaResource::getUrl('create', ['paciente' => $this->getOwnerRecord()->id])),
            ])
            ->recordActions([FichaResource::acaoPrincipal(), FichaResource::acaoPdf()])
            ->recordUrl(fn (Ficha $r) => FichaResource::getUrl('view', ['record' => $r]))
            ->emptyStateHeading('Nenhuma ficha ainda')
            ->emptyStateDescription('Crie a ficha antes do procedimento.');
    }
}
