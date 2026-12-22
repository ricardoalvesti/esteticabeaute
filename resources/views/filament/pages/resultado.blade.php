@php use App\Support\Dinheiro; @endphp
<x-filament-panels::page>
    <section class="es-cartao">
        <div class="es-cartao-cab">
            <button type="button" class="es-botao" wire:click="mes(-1)" aria-label="Mês anterior">◄</button>
            <h3>{{ $periodo }}</h3>
            <button type="button" class="es-botao" wire:click="mes(1)" aria-label="Mês seguinte">►</button>
        </div>
        <div class="es-periodo">
            <label>De <input type="date" wire:model.live="de"></label>
            <label>Até <input type="date" wire:model.live="ate"></label>
        </div>
        @foreach (['Recebido dos pacientes' => $r['recebido'], 'Taxas da maquininha' => -$r['taxas'], 'Pago pela clínica' => -$r['pago']] as $rotulo => $valor)
            <div class="es-linha"><span class="es-quem">{{ $rotulo }}</span><strong>{{ Dinheiro::formatar($valor) }}</strong></div>
        @endforeach
        <div class="es-linha">
            <span class="es-quem"><strong>Sobrou</strong><small>recebido menos taxas e menos o que foi pago</small></span>
            <strong @class(['es-sobrou', 'es-negativo' => $r['sobrou'] < 0])>{{ Dinheiro::formatar($r['sobrou']) }}</strong>
        </div>
    </section>

    @foreach (['porForma' => 'Recebido por forma de pagamento', 'porCategoria' => 'Pago por categoria'] as $chave => $titulo)
        <section class="es-cartao">
            <div class="es-cartao-cab"><h3>{{ $titulo }}</h3></div>
            @forelse ($r[$chave] as $nome => $valor)
                <div class="es-linha"><span class="es-quem">{{ $nome }}</span><strong>{{ Dinheiro::formatar($valor) }}</strong></div>
            @empty
                <p class="es-vazio-texto">Nada neste período.</p>
            @endforelse
        </section>
    @endforeach

    <section class="es-cartao">
        <div class="es-cartao-cab"><h3>Ainda em aberto no período</h3></div>
        <div class="es-linha"><span class="es-quem">A receber dos pacientes</span><strong>{{ Dinheiro::formatar($r['aReceber']) }}</strong></div>
        <div class="es-linha"><span class="es-quem">A pagar pela clínica</span><strong>{{ Dinheiro::formatar($r['aPagar']) }}</strong></div>
    </section>
</x-filament-panels::page>
