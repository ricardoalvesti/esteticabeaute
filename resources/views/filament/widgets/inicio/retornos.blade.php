<x-filament-widgets::widget>
    <section class="es-cartao">
        <div class="es-cartao-cab">
            <h3>Retornos para combinar @if ($total) <span class="es-bolinha">{{ $total }}</span> @endif</h3>
            <a href="{{ $urlTodos }}" wire:navigate>Ver todos →</a>
        </div>

        @if ($total === 0)
            <p class="es-vazio-texto">Nenhum retorno a combinar. Quando um atendimento com manutenção for realizado, o retorno aparece aqui.</p>
        @endif

        @foreach (['atrasados' => 'Atrasados', 'semana' => 'Esta semana', 'depois' => 'Próximas semanas'] as $chave => $titulo)
            @if ($grupos[$chave]->isNotEmpty())
                <p @class(['es-divisor', 'es-divisor-atraso' => $chave === 'atrasados'])>{{ $titulo }} · {{ $grupos[$chave]->count() }}</p>
                @foreach ($grupos[$chave]->take($chave === 'depois' ? 3 : 6) as $a)
                    <div class="es-linha">
                        <img src="{{ $a->paciente?->avatarUrl() }}" alt="" class="es-avatar">
                        <span class="es-quem">
                            @if ($chave === 'atrasados') <strong>{{ $a->paciente?->nome }}</strong> @else {{ $a->paciente?->nome }} @endif
                            <small>{{ $a->procedimento?->nome }} · {{ $texto($a) }}</small>
                        </span>
                        @if ($link = $whatsapp($a))
                            <a href="{{ $link }}" target="_blank" rel="noopener" class="es-botao es-botao-zap">
                                <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="h-5 w-5" /> Chamar
                            </a>
                        @endif
                    </div>
                @endforeach
                @if ($chave === 'depois' && $grupos[$chave]->count() > 3)
                    <p class="es-mais">e mais {{ $grupos[$chave]->count() - 3 }} até {{ $grupos[$chave]->last()->retorno_previsto_em->format('d/m') }}</p>
                @endif
            @endif
        @endforeach

        @foreach ($pendencias as $p)
            <div class="es-aviso">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5" />
                <span>{{ $p }}</span>
                <a href="{{ $urlFichas }}" wire:navigate>Resolver</a>
            </div>
        @endforeach

        @foreach ($contas as $c)
            <div class="es-aviso">
                <x-filament::icon icon="heroicon-o-receipt-percent" class="h-5 w-5" />
                <span>{{ $c }}</span>
                <a href="{{ $urlContas }}" wire:navigate>Ver contas</a>
            </div>
        @endforeach

        @foreach ($estoque as $e)
            <div class="es-aviso">
                <x-filament::icon icon="heroicon-o-archive-box" class="h-5 w-5" />
                <span>{{ $e }}</span>
                <a href="{{ $urlEstoque }}" wire:navigate>Ver estoque</a>
            </div>
        @endforeach

    </section>

    <section class="es-cartao">
        <div class="es-numeros" aria-label="Números do mês">
            <div><strong>{{ $mes['atendimentos'] }}</strong><span>atendimentos realizados no mês</span></div>
            <div><strong>{{ $mes['novos'] }}</strong><span>pacientes novos no mês</span></div>
            <div><strong>{{ $mes['faltas'] }}</strong><span>{{ $mes['faltas'] === 1 ? 'falta' : 'faltas' }} no mês</span></div>
        </div>
    </section>
</x-filament-widgets::widget>
