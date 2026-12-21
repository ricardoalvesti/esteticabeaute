<?php

namespace App\Filament\Clinica\Resources\Fichas\Pages;

use App\Filament\Clinica\Resources\Fichas\Concerns\GerenciaMapa;
use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\PermissoesFicha;
use App\Domain\Fichas\StatusFicha;
use App\Domain\Fichas\TermoRenderizado;
use App\Domain\Fichas\TipoPlano;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/** Resumo da ficha e os próximos passos. */
class VerFicha extends Page
{
    use GerenciaMapa;
    use InteractsWithRecord;

    protected static string $resource = FichaResource::class;

    protected string $view = 'filament.fichas.ver';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    /** Só esta tela abre ficha excluída (para consulta); as de edição continuam sem encontrá-la. */
    protected function resolveRecord(int|string $key): Model
    {
        return Ficha::withTrashed()->findOrFail($key);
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
        $paciente = $this->ficha()->paciente;

        return implode(' · ', array_filter([$paciente->nome, $paciente->idadeTexto(), $this->ficha()->status->getLabel(), $this->ficha()->trashed() ? 'Excluída' : null]));
    }

    private function aberta(): bool
    {
        return ! $this->ficha()->trashed();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')->label('PDF')->icon(Heroicon::OutlinedPrinter)->color('gray')
                ->url(fn () => route('fichas.pdf', $this->record->getKey()), shouldOpenInNewTab: true),
            Action::make('finalizar')->label('Finalizar e assinar')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                ->visible(fn () => $this->aberta() && $this->ficha()->status === StatusFicha::Assinada && PermissoesFicha::aplica(auth()->user()))
                ->modalHeading('Declaração do profissional')
                ->modalDescription(fn () => TermoRenderizado::de($this->ficha())['profissional'])
                ->modalSubmitActionLabel('Assinar e finalizar')
                ->fillForm(fn () => ['conselho' => auth()->user()->conselho, 'conselho_numero' => auth()->user()->conselho_numero])
                ->schema([
                    TextInput::make('conselho')->label('Conselho de classe')->placeholder('Ex.: CRBM, CRM, COREN')->required()->maxLength(40),
                    TextInput::make('conselho_numero')->label('Nº de inscrição')->required()->maxLength(40),
                    ViewField::make('assinatura')->label('Sua assinatura')->view('filament.forms.assinatura'),
                ])
                ->action(function (array $data, Action $action): void {
                    try {
                        FichaFluxo::finalizar($this->ficha(), auth()->user(), (string) ($data['assinatura'] ?? ''), $data['conselho'], $data['conselho_numero']);
                    } catch (FichaInvalida|FichaTravada $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                        $action->halt();
                    }

                    $this->record = $this->ficha()->fresh();
                    Notification::make()->title('Ficha finalizada')->success()->send();
                }),
            Action::make('aplicacao')->label('Registrar aplicação')->icon(Heroicon::OutlinedMapPin)
                ->visible(fn () => $this->aberta() && $this->ficha()->status === StatusFicha::Assinada && PermissoesFicha::aplica(auth()->user()) && $this->ficha()->tipoPlano() !== TipoPlano::Nenhum)
                ->url(fn () => FichaResource::getUrl('aplicacao', ['record' => $this->record])),
            Action::make('termo')->label('Termo e assinatura')->icon(Heroicon::OutlinedPencil)->color('accent')
                ->visible(fn () => $this->aberta() && $this->ficha()->rascunho())
                ->url(fn () => route('fichas.termo', $this->record->getKey())),
            Action::make('continuar')->label('Continuar anamnese')->icon(Heroicon::OutlinedPencilSquare)
                ->visible(fn () => $this->aberta() && $this->ficha()->rascunho())
                ->url(fn () => FichaResource::getUrl('anamnese', ['record' => $this->record])),
            Action::make('novaVersao')->label('Corrigir (nova versão)')->icon(Heroicon::OutlinedDocumentDuplicate)->color('gray')
                ->visible(fn () => $this->aberta() && ($this->ficha()->status === StatusFicha::Revogada
                    || ($this->ficha()->status === StatusFicha::Assinada && ! $this->ficha()->mapas()->exists())))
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
                ->visible(fn () => $this->aberta() && $this->ficha()->status === StatusFicha::Assinada && $this->ficha()->temRevogacao())
                ->url(fn () => route('fichas.revogacao', $this->record->getKey())),
            FichaResource::acaoExcluir()->record(fn () => $this->ficha())
                ->after(function (): void {
                    if (Ficha::withTrashed()->find($this->record->getKey())?->trashed()) {
                        $this->redirect(FichaResource::getUrl('index'));
                    }
                }),
        ];
    }
}
