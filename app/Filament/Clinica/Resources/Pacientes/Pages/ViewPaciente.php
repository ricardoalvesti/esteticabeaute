<?php

namespace App\Filament\Clinica\Resources\Pacientes\Pages;

use App\Filament\Clinica\Resources\Pacientes\PacienteResource;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Mensagens\Models\MensagemPronta;
use App\Support\Fuso;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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

    /** WhatsApp: conversa em branco ou uma das mensagens prontas (com o próximo atendimento, se houver). */
    private function acaoWhatsapp($paciente): Action|ActionGroup
    {
        $mensagens = MensagemPronta::query()->where('ativo', true)->orderBy('nome')->get();
        $branco = Action::make('whatsapp')->label('WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('success')->outlined()
            ->url($paciente->linkWhatsapp(), shouldOpenInNewTab: true);

        if ($mensagens->isEmpty()) {
            return $branco;
        }

        $proximo = Atendimento::query()->with(['procedimento', 'profissional'])->where('paciente_id', $paciente->id)
            ->where('status', StatusAtendimento::Agendado)->where('data_hora', '>=', Fuso::agora())->orderBy('data_hora')->first();

        return ActionGroup::make([
            $branco->label('Conversa em branco')->outlined(false),
            ...$mensagens->map(fn (MensagemPronta $m) => Action::make('msg'.$m->id)->label($m->nome)->icon(Heroicon::OutlinedChatBubbleLeftEllipsis)
                ->url($m->link($paciente, $proximo), shouldOpenInNewTab: true))->all(),
        ])->label('WhatsApp')->icon(Heroicon::OutlinedChatBubbleLeftRight)->color('success')->button()->outlined();
    }

    protected function getHeaderActions(): array
    {
        $paciente = $this->getRecord();

        return array_values(array_filter([
            $paciente->linkWhatsapp() ? $this->acaoWhatsapp($paciente) : null,
            ...PacienteResource::acoesDeLinha(),
        ]));
    }
}
