<?php

namespace App\Filament\Clinica\Resources\Pacientes\Pages;

use App\Filament\Clinica\Resources\Pacientes\PacienteResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** Ficha do paciente: cabeçalho com foto e alertas, e abas Dados · Procedimentos · Exames · Protocolos · Mapas · Suplementação. */
class ViewPaciente extends ViewRecord
{
    protected static string $resource = PacienteResource::class;

    protected static ?string $title = 'Ficha do paciente';

    public function getHeading(): string|Htmlable
    {
        return view('filament.pacientes.titulo', ['paciente' => $this->getRecord()]);
    }

    public function getBreadcrumb(): string
    {
        return $this->getRecord()->nome;
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return 'Dados';
    }

    public function getContentTabIcon(): ?string
    {
        return 'heroicon-o-user';
    }

    protected function getHeaderActions(): array
    {
        $paciente = $this->getRecord();

        return array_values(array_filter([
            $paciente->linkWhatsapp()
                ? Action::make('whatsapp')->label('WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('success')->outlined()
                    ->url($paciente->linkWhatsapp(), shouldOpenInNewTab: true)
                : null,
            ...PacienteResource::acoesDeLinha(),
        ]));
    }
}
