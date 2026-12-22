@php use App\Domain\Inicio\PainelInicio; @endphp
<x-filament-widgets::widget>
    <div class="es-dia">
        {{-- Quem vem agora: a foto em lente e as ações a um toque. --}}
        <section class="es-cartao es-proximo">
            @if ($proximo)
                <img src="{{ $proximo->paciente?->avatarUrl() }}" alt="" class="es-lente">
                <span class="es-tag-agora">Próximo · {{ PainelInicio::quando($proximo) }}</span>
                <a href="{{ $url($proximo) }}" wire:navigate class="es-proximo-nome">{{ $proximo->paciente?->nome }}</a>
                <p>{{ $proximo->data_hora->format('H:i') }}@if ($proximo->procedimento) · {{ $proximo->procedimento->nome }}@endif</p>
                <div class="es-agora-botoes">
                    <button type="button" class="es-botao es-botao-pri" wire:click="marcar({{ $proximo->id }}, 'realizado')">
                        <x-filament::icon icon="heroicon-o-check" class="h-5 w-5" /> Realizado
                    </button>
                    <button type="button" class="es-botao" wire:click="marcar({{ $proximo->id }}, 'faltou')" wire:confirm="Registrar falta de {{ $proximo->paciente?->nome }}?">Faltou</button>
                    @if ($link = $whatsapp($proximo))
                        <a href="{{ $link }}" target="_blank" rel="noopener" class="es-botao es-botao-zap es-botao-icone" aria-label="Chamar no WhatsApp">
                            <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="h-5 w-5" />
                        </a>
                    @endif
                </div>
            @else
                <span class="es-lente es-lente-vazia"><x-filament::icon icon="heroicon-o-calendar-days" /></span>
                <p>{{ $feitos->isEmpty() ? 'Nenhum atendimento agendado para hoje.' : 'Todos os atendimentos de hoje já foram resolvidos.' }}</p>
                <a href="{{ $urlNovo }}" wire:navigate class="es-botao es-botao-acc">Novo atendimento</a>
            @endif
        </section>

        <section class="es-cartao es-lista-dia">
            <div class="es-cartao-cab">
                <h3>Agenda de hoje</h3>
                <a href="{{ $urlAgenda }}" wire:navigate>Ver agenda →</a>
            </div>

            @if ($proximo)
                <div class="es-linha es-linha-proximo">
                    <span class="es-hora">{{ $proximo->data_hora->format('H:i') }}</span>
                    <a href="{{ $url($proximo) }}" wire:navigate class="es-quem">{{ $proximo->paciente?->nome }}<small>{{ $proximo->procedimento?->nome }}</small></a>
                    <span class="es-tag">Próximo</span>
                </div>
            @elseif ($feitos->isEmpty() && $amanha->isEmpty())
                <p class="es-vazio-texto">Os próximos horários aparecem aqui.</p>
            @endif

            @foreach ($seguintes as $a)
                <div class="es-linha">
                    <span class="es-hora">{{ $a->data_hora->format('H:i') }}</span>
                    <img src="{{ $a->paciente?->avatarUrl() }}" alt="" class="es-avatar">
                    <a href="{{ $url($a) }}" wire:navigate class="es-quem">{{ $a->paciente?->nome }}<small>{{ $a->procedimento?->nome }}</small></a>
                    <button type="button" class="es-botao es-botao-icone" wire:click="marcar({{ $a->id }}, 'realizado')" aria-label="Marcar como realizado" title="Realizado">
                        <x-filament::icon icon="heroicon-o-check" class="h-5 w-5" />
                    </button>
                </div>
            @endforeach

            @if ($feitos->isNotEmpty())
                <details class="es-feitos" open>
                    <summary>{{ $feitos->count() }} já {{ $feitos->count() === 1 ? 'resolvido' : 'resolvidos' }}</summary>
                    @foreach ($feitos as $a)
                        <div class="es-linha es-linha-feita">
                            <span class="es-hora">{{ $a->data_hora->format('H:i') }}</span>
                            <img src="{{ $a->paciente?->avatarUrl() }}" alt="" class="es-avatar">
                            <a href="{{ $url($a) }}" wire:navigate class="es-quem">{{ $a->paciente?->nome }}<small>{{ $a->procedimento?->nome }}</small></a>
                            @if ($vende && $a->vendaAtiva)
                                <a href="{{ $urlVenda($a) }}" wire:navigate class="es-botao">Cobrado</a>
                            @elseif ($vende && $a->sessao)
                                @if ($link = $urlPacotes($a))
                                    <a href="{{ $link }}" wire:navigate class="es-botao">Pacote</a>
                                @else
                                    <span class="es-botao">Pacote</span>
                                @endif
                            @elseif ($vende && $a->status === \App\Domain\Atendimentos\StatusAtendimento::Realizado)
                                <a href="{{ $urlCobrar($a) }}" wire:navigate class="es-botao es-botao-pri">Cobrar</a>
                            @endif
                            <x-filament::badge :color="$a->status->getColor()">{{ $a->status->getLabel() }}</x-filament::badge>
                        </div>
                    @endforeach
                </details>
            @endif

            @if ($amanha->isNotEmpty())
                <p class="es-divisor">Amanhã · {{ $amanha->count() }} {{ $amanha->count() === 1 ? 'atendimento' : 'atendimentos' }}</p>
                @foreach ($amanha->take(5) as $a)
                    <div class="es-linha">
                        <span class="es-hora">{{ $a->data_hora->format('H:i') }}</span>
                        <img src="{{ $a->paciente?->avatarUrl() }}" alt="" class="es-avatar">
                        <a href="{{ $url($a) }}" wire:navigate class="es-quem">{{ $a->paciente?->nome }}<small>{{ $a->procedimento?->nome }}</small></a>
                        @if ($link = $whatsapp($a))
                            <a href="{{ $link }}" target="_blank" rel="noopener" class="es-botao es-botao-zap">
                                <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="h-5 w-5" /> Lembrar
                            </a>
                        @endif
                    </div>
                @endforeach
            @endif
        </section>
    </div>
</x-filament-widgets::widget>
