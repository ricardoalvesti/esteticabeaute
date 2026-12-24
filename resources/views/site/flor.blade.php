{{-- A flor da marca em desenho. $classe, $id (cores únicas na página) e $anima (opcional: desabrocha ao abrir). --}}
@php
    $camadas = [
        [[-84, 84, -62, 62, -38, 38, -13, 13], 2.75, 'a', .42],
        [[-70, 70, -46, 46, -22, 22, 0], 2.3, 'b', .6],
        [[-54, 54, -28, 28], 1.8, 'c', .72],
        [[0], 1.95, 'c', .9],
    ];
    $cores = ['a' => ['#b9674c', '#eab9a5'], 'b' => ['#cc8166', '#f8dccf'], 'c' => ['#e3a48c', '#fff3ec']];
@endphp
<svg class="{{ $classe }}" viewBox="-290 -290 580 300" aria-hidden="true" focusable="false">
    <defs>
        @foreach ($cores as $cor => [$base, $ponta])
            <linearGradient id="{{ $id }}-{{ $cor }}" x1="0" y1="1" x2="0" y2="0"><stop offset="0" stop-color="{{ $base }}"/><stop offset="1" stop-color="{{ $ponta }}"/></linearGradient>
        @endforeach
    </defs>
    <g stroke="#fff" stroke-opacity=".55">
        @foreach ($camadas as $n => [$angulos, $escala, $cor, $opacidade])
            @foreach ($angulos as $angulo)
                <path @if ($anima ?? false) class="pt" style="--a:{{ $angulo }}deg;--e:{{ $escala }};--d:{{ round((3 - $n) * .13 + abs($angulo) * .0016, 2) }}s" @endif d="M0 0C-34-30-30-82 0-104 30-82 34-30 0 0" transform="rotate({{ $angulo }}) scale({{ $escala }})" fill="url(#{{ $id }}-{{ $cor }})" fill-opacity="{{ $opacidade }}" stroke-width="{{ round(.9 / $escala, 2) }}"/>
            @endforeach
        @endforeach
    </g>
</svg>
