@php use App\Support\Dinheiro; @endphp
<x-filament-panels::page>
    <div class="es-periodo">
        <label>Até <input type="date" wire:model.live="ate"></label>
    </div>

    @if ($semProfissional)
        <p class="es-vazio-texto">{{ $semProfissional === 1 ? '1 item vendido está' : $semProfissional.' itens vendidos estão' }} sem profissional e não gera comissão.</p>
    @endif

    @forelse ($pendentes as $id => $linhas)
        <section class="es-cartao">
            <div class="es-cartao-cab">
                <h3>{{ $nomes[$id] ?? 'Profissional' }}</h3>
                <strong class="es-sobrou">{{ Dinheiro::formatar($linhas->sum('valor')) }}</strong>
            </div>
            @if ($linhas->sum('valor') > 0)
                {{ ($this->fecharAction)(['profissional' => $id]) }}
            @else
                <p class="es-vazio-texto">Ajuste que fica para o próximo fechamento.</p>
            @endif
            <details>
                <summary class="es-detalhar">Ver {{ $linhas->count() === 1 ? '1 item' : $linhas->count().' itens' }}</summary>
                @include('filament.pages.comissao-linhas')
            </details>
        </section>
    @empty
        <section class="es-cartao"><p class="es-vazio-texto">Nada a pagar até essa data.</p></section>
    @endforelse

    @if ($fechamentos->isNotEmpty())
        <section class="es-cartao">
            <div class="es-cartao-cab"><h3>Fechamentos</h3></div>
            @foreach ($fechamentos as $f)
                <div class="es-linha">
                    <span class="es-quem">{{ $f->profissional->name }}
                        <small>até {{ $f->ate->format('d/m/Y') }} · {{ $f->cancelado_em ? 'cancelado: '.$f->motivo_cancelamento : ($f->despesa?->pago_em ? 'pago' : 'a pagar') }}</small>
                    </span>
                    <strong>{{ Dinheiro::formatar(Dinheiro::doBanco($f->total)) }}</strong>
                    @unless ($f->cancelado_em) {{ ($this->cancelarAction)(['fechamento' => $f->id]) }} @endunless
                </div>
            @endforeach
        </section>
    @endif

    <x-filament-actions::modals />
</x-filament-panels::page>
