<?php

namespace App\Filament\Clinica\Resources\Pacientes\RelationManagers;

use App\Domain\Exames\Models\ResultadoExame;
use App\Filament\Clinica\Resources\Exames\ResultadoExameResource;
use App\Filament\Clinica\Resources\Exames\SolicitacaoExameResource;
use App\Support\Fuso;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Aba "Exames": arquivos enviados (pela equipe ou pelo paciente) e atalho para solicitar novos. */
class ExamesRelationManager extends RelationManager
{
    protected static string $relationship = 'resultados';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedBeaker;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return 'Exames';
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->resultados()->count();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('exame'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('exame.nome')->label('Exame')->placeholder('Outro exame')->weight('semibold')
                    ->description(fn (ResultadoExame $r) => $r->nome_original),
                TextColumn::make('coletado_em')->label('Coletado em')->date('d/m/Y')->placeholder('—'),
                TextColumn::make('origem')->label('Enviado por')->badge()
                    ->formatStateUsing(fn (?string $state) => $state === 'paciente' ? 'Paciente' : 'Equipe')
                    ->color(fn (?string $state) => $state === 'paciente' ? 'accent' : 'gray'),
                TextColumn::make('created_at')->label('Enviado em')->dateTime('d/m/Y H:i')->timezone(Fuso::nome()),
            ])
            ->headerActions([
                Action::make('enviar')->label('Anexar resultado')->icon(Heroicon::OutlinedPaperClip)->color('accent')
                    ->url(fn () => ResultadoExameResource::getUrl('create', ['paciente' => $this->getOwnerRecord()->id])),
                Action::make('solicitar')->label('Solicitar exames')->icon(Heroicon::OutlinedClipboardDocumentList)->color('gray')
                    ->url(fn () => SolicitacaoExameResource::getUrl('create', ['paciente' => $this->getOwnerRecord()->id])),
            ])
            ->recordActions([
                Action::make('ver')->label('Ver')->icon(Heroicon::OutlinedEye)
                    ->url(fn (ResultadoExame $r) => route('resultados-exame.arquivo', $r->id), shouldOpenInNewTab: true),
            ])
            ->emptyStateHeading('Nenhum exame ainda')
            ->emptyStateDescription('Anexe um resultado ou solicite exames ao paciente.');
    }
}
