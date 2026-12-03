<?php

namespace App\Filament\Clinica\Resources\Fichas\Pages;

use App\Domain\Fichas\Models\Ficha;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use Filament\Actions\Action;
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
            Action::make('termo')->label('Termo e assinatura')->icon(Heroicon::OutlinedPencil)->color('accent')
                ->visible(fn () => $this->ficha()->rascunho())
                ->url(fn () => route('fichas.termo', $this->record->getKey())),
            Action::make('continuar')->label('Continuar anamnese')->icon(Heroicon::OutlinedPencilSquare)
                ->visible(fn () => $this->ficha()->rascunho())
                ->url(fn () => FichaResource::getUrl('anamnese', ['record' => $this->record])),
        ];
    }
}
