{{-- Fotos do procedimento (antes / depois) dos mapas. Recebe $mapas (coleção ou lista). --}}
@php
    $disco = \Illuminate\Support\Facades\Storage::disk('docs');
    $rotulos = \App\Domain\Aplicacao\Models\MapaAplicacao::ROTULOS_FOTO;
    $fotosPdf = collect($mapas)->flatMap(fn ($m) => collect($m?->fotos ?? [])->map(fn ($f) => $f + ['sessao' => $m->sessao]))
        ->filter(fn ($f) => $disco->exists($f['p']));
@endphp
@if ($fotosPdf->isNotEmpty())
    <div class="caixa" style="border:1px solid #ddd; border-radius:6px; padding:8px; margin-top:12px">
        <strong>Fotos do procedimento</strong>
        <div style="margin-top:6px">
            @foreach ($fotosPdf as $f)
                <div style="display:inline-block; margin:0 8px 8px 0; text-align:center; vertical-align:top">
                    <img src="data:image/jpeg;base64,{{ base64_encode($disco->get($f['p'])) }}" alt="Foto" style="height:140px; width:auto; border:1px solid #ddd">
                    <div style="font-size:11px">{{ $rotulos[$f['rotulo']] ?? '' }}{{ $f['sessao'] ? ' · '.$f['sessao'].'ª sessão' : '' }}</div>
                </div>
            @endforeach
        </div>
    </div>
@endif
