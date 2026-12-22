<div class="space-y-3">
    @foreach ($linhas as $linha)
        <div>
            <p class="font-semibold">{{ $linha['nome'] }} · {{ \App\Support\Dinheiro::formatar($linha['valor']) }}</p>

            @if ($linha['pendencias'])
                <ul class="mt-1 space-y-1 text-sm">
                    @foreach ($linha['pendencias'] as $pendencia)
                        <li>
                            {{ $pendencia['texto'] }}
                            @if ($pendencia['url'])
                                <a href="{{ $pendencia['url'] }}" class="inline-flex min-h-11 items-center font-semibold underline">Preencher</a>
                            @else
                                <span class="opacity-70">Peça ao administrador.</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @elseif ($linha['semCpf'])
                <p class="text-sm">O paciente não tem CPF: a nota sai sem identificação.</p>
            @endif
        </div>
    @endforeach
</div>
