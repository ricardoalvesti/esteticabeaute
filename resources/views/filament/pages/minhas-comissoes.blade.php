@php use App\Support\Dinheiro; @endphp
<x-filament-panels::page>
    <section class="es-cartao">
        <div class="es-cartao-cab">
            <h3>Ainda não fechado</h3>
            <strong class="es-sobrou">{{ Dinheiro::formatar($pendentes->sum('valor')) }}</strong>
        </div>
        @include('filament.pages.comissao-linhas', ['linhas' => $pendentes])
    </section>

    @foreach ($fechamentos as $f)
        <section class="es-cartao">
            <div class="es-cartao-cab">
                <h3>Até {{ $f->ate->format('d/m/Y') }} · {{ $f->despesa?->pago_em ? 'pago em '.$f->despesa->pago_em->format('d/m/Y') : 'a receber' }}</h3>
                <strong>{{ Dinheiro::formatar(Dinheiro::doBanco($f->total)) }}</strong>
            </div>
            <details>
                <summary class="es-detalhar">Ver itens</summary>
                @include('filament.pages.comissao-linhas', ['linhas' => $f->comissoes->map(fn ($c) => ['descricao' => $c->descricao, 'data' => $c->data, 'valor' => Dinheiro::doBanco($c->valor)])])
            </details>
        </section>
    @endforeach
</x-filament-panels::page>
