<?php

namespace App\Filament\Clinica\Resources\Fichas\Pages;

use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\PermissoesFicha;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Fichas\TipoPlano;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** Resumo da ficha e os próximos passos. */
class VerFicha extends Page
{
    use InteractsWithRecord;

    protected static string $resource = FichaResource::class;

    protected string $view = 'filament.fichas.ver';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function ficha(): Ficha
    {
        /** @var Ficha $ficha */
        $ficha = $this->getRecord();

        return $ficha;
    }

    public function getTitle(): string|Htmlable
    {
        return $this->ficha()->nome();
    }

    public function getSubheading(): ?string
    {
        return $this->ficha()->paciente->nome.' · '.$this->ficha()->status->getLabel();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('aplicacao')->label('Registrar aplicação')->icon(Heroicon::OutlinedMapPin)
                ->visible(fn () => $this->ficha()->status === StatusFicha::Assinada && PermissoesFicha::aplica(auth()->user()) && $this->ficha()->tipoPlano() !== TipoPlano::Nenhum)
                ->url(fn () => FichaResource::getUrl('aplicacao', ['record' => $this->record])),
            Action::make('termo')->label('Termo e assinatura')->icon(Heroicon::OutlinedPencil)->color('accent')
                ->visible(fn () => $this->ficha()->rascunho())
                ->url(fn () => route('fichas.termo', $this->record->getKey())),
            Action::make('continuar')->label('Continuar anamnese')->icon(Heroicon::OutlinedPencilSquare)
                ->visible(fn () => $this->ficha()->rascunho())
                ->url(fn () => FichaResource::getUrl('anamnese', ['record' => $this->record])),
            Action::make('novaVersao')->label('Corrigir (nova versão)')->icon(Heroicon::OutlinedDocumentDuplicate)->color('gray')
                ->visible(fn () => $this->ficha()->status === StatusFicha::Revogada
                    || ($this->ficha()->status === StatusFicha::Assinada && ! $this->ficha()->mapas()->exists()))
                ->requiresConfirmation()
                ->modalDescription('Cria uma cópia em rascunho, com o modelo atual. O paciente precisa assinar de novo.')
                ->action(function (): void {
                    try {
                        $nova = FichaFluxo::novaVersao($this->ficha(), auth()->user());
                    } catch (FichaInvalida|FichaTravada $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();

                        return;
                    }

                    $this->redirect(FichaResource::getUrl('anamnese', ['record' => $nova]));
                }),
            Action::make('revogar')->label('Revogar consentimento')->icon(Heroicon::OutlinedNoSymbol)->color('danger')
                ->visible(fn () => $this->ficha()->status === StatusFicha::Assinada)
                ->url(fn () => route('fichas.revogacao', $this->record->getKey())),
        ];
    }
}
