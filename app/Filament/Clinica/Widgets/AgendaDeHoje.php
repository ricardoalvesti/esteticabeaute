<?php

namespace App\Filament\Clinica\Widgets;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Financeiro\PermissoesFinanceiro;
use App\Domain\Inicio\PainelInicio;
use App\Domain\Mensagens\Models\MensagemPronta;
use App\Filament\Clinica\Pages\Agenda;
use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
use App\Filament\Clinica\Resources\Financeiro\Acoes\CobrarNotificacao;
use App\Filament\Clinica\Resources\Financeiro\VendaResource;
use App\Filament\Clinica\Resources\Pacientes\PacienteResource;
use Filament\Notifications\Notification;
use Filament\Widgets\Widget;

/** O dia como ele acontece: o próximo paciente em destaque, com Realizado e Faltou a um toque. */
class AgendaDeHoje extends Widget
{
    protected string $view = 'filament.widgets.inicio.agenda-de-hoje';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 2];

    protected static bool $isLazy = false;

    protected static ?int $sort = 3;

    public function marcar(int $id, string $status): void
    {
        $novo = StatusAtendimento::tryFrom($status);
        $atendimento = Atendimento::query()->where('status', StatusAtendimento::Agendado->value)->find($id);

        if (! $atendimento || ! in_array($novo, [StatusAtendimento::Realizado, StatusAtendimento::Faltou], true)) {
            return;
        }

        $atendimento->update(['status' => $novo]);

        $aviso = Notification::make()
            ->title($novo === StatusAtendimento::Realizado ? 'Atendimento realizado' : 'Falta registrada')
            ->success();

        CobrarNotificacao::em($aviso, $atendimento)->send();

        $this->dispatch('es-inicio-atualizar');
    }

    protected function getViewData(): array
    {
        $painel = app(PainelInicio::class);
        $hoje = $painel->hoje();
        $confirmacao = MensagemPronta::doTipo('confirmacao');

        return [
            'proximo' => $hoje['pendentes']->first(),
            'seguintes' => $hoje['pendentes']->slice(1),
            'feitos' => $hoje['feitos'],
            'amanha' => $painel->amanha(),
            'whatsapp' => fn (Atendimento $a) => $a->paciente ? ($confirmacao?->link($a->paciente, $a) ?? $a->paciente->linkWhatsapp()) : null,
            'url' => fn (Atendimento $a) => AtendimentoResource::getUrl('edit', ['record' => $a]),
            'vende' => PermissoesFinanceiro::vende(auth()->user()),
            'urlCobrar' => fn (Atendimento $a) => VendaResource::urlCobrar($a),
            'urlVenda' => fn (Atendimento $a) => VendaResource::getUrl('view', ['record' => $a->vendaAtiva]),
            'urlPacotes' => fn (Atendimento $a) => PacienteResource::urlPacotes($a->paciente),
            'urlAgenda' => Agenda::getUrl(),
            'urlNovo' => AtendimentoResource::getUrl('create'),
        ];
    }
}
