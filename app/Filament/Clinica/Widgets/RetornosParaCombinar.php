<?php

namespace App\Filament\Clinica\Widgets;

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Inicio\PainelInicio;
use App\Domain\Mensagens\Models\MensagemPronta;
use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
use App\Filament\Clinica\Resources\Estoque\EstoqueResource;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
use App\Filament\Clinica\Resources\Financeiro\DespesaResource;
use Filament\Widgets\Widget;
use Livewire\Attributes\On;

/** Retornos (atrasados primeiro), pendências da equipe e os números do mês. */
class RetornosParaCombinar extends Widget
{
    protected string $view = 'filament.widgets.inicio.retornos';

    protected int|string|array $columnSpan = ['default' => 'full', 'xl' => 1];

    protected static bool $isLazy = false;

    protected static ?int $sort = 4;

    #[On('es-inicio-atualizar')]
    public function atualizar(): void {}

    protected function getViewData(): array
    {
        $painel = app(PainelInicio::class);
        $grupos = $painel->retornos();
        $mensagem = MensagemPronta::doTipo('retorno');

        return [
            'grupos' => $grupos,
            'total' => $grupos->sum(fn ($g) => $g->count()),
            'pendencias' => $painel->pendencias(),
            'estoque' => EstoqueResource::canAccess() ? $painel->estoque() : [],
            'contas' => DespesaResource::canAccess() ? $painel->contas() : [],
            'urlContas' => DespesaResource::getUrl('index'),
            'mes' => $painel->numerosDoMes(),
            'whatsapp' => fn (Atendimento $a) => $a->paciente ? ($mensagem?->link($a->paciente, $a) ?? $a->paciente->linkWhatsapp()) : null,
            'texto' => fn (Atendimento $a) => PainelInicio::textoRetorno($a),
            'urlEstoque' => EstoqueResource::getUrl('index'),
            'urlFichas' => FichaResource::getUrl('index'),
            'urlTodos' => AtendimentoResource::getUrl('index'),
        ];
    }
}
