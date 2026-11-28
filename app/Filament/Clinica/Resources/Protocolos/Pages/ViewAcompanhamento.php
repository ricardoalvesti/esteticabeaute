<?php

namespace App\Filament\Clinica\Resources\Protocolos\Pages;

use App\Domain\Protocolos\Models\Acompanhamento;
use App\Filament\Clinica\Resources\Protocolos\AcompanhamentoResource;
use Filament\Resources\Pages\ViewRecord;

class ViewAcompanhamento extends ViewRecord
{
    protected static string $resource = AcompanhamentoResource::class;

    public function getTitle(): string
    {
        /** @var Acompanhamento $r */
        $r = $this->getRecord();

        return ($r->protocolo?->nome ?? 'Protocolo').' · '.($r->paciente?->nome ?? '');
    }
}
