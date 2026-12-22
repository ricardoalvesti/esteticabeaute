@php use App\Domain\Inicio\PainelInicio; @endphp
<x-filament-widgets::widget>
    <section class="es-cartao">
        <div class="es-cartao-cab">
            <h3>Agenda de hoje</h3>
            <a href="{{ $urlAgenda }}" wire:navigate>Ver agenda →</a>
        </div>

        @if ($proximo)
            <div class="es-agora">
                <span class="es-hora">{{ $proximo->data_hora->format('H:i') }}</span>
                <img src="{{ $proximo->paciente?->avatarUrl() }}" alt="" class="es-avatar">
                <a href="{{ $url($proximo) }}" wire:navigate class="es-quem">
                    <span class="es-tag-agora">Próximo · {{ PainelInicio::quando($proximo) }}</span>
                    <strong>{{ $proximo->paciente?->nome }}</strong>
                    <small>{{ $proximo->procedimento?->nome }}</small>
                </a>
                <div class="es-agora-botoes">
                    <button type="button" class="es-botao es-botao-salvia" wire:click="marcar({{ $proximo->id }}, 'realizado')">
                        <x-filament::icon icon="heroicon-o-check" class="h-5 w-5" /> Realizado
                    </button>
                    <button type="button" class="es-botao" wire:click="marcar({{ $proximo->id }}, 'faltou')" wire:confirm="Registrar falta de {{ $proximo->paciente?->nome }}?">Faltou</button>
                    @if ($link = $whatsapp($proximo))
                        <a href="{{ $link }}" target="_blank" rel="noopener" class="es-botao es-botao-zap" aria-label="Chamar no WhatsApp">
                            <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="h-5 w-5" />
                        </a>
                    @endif
                </div>
            </div>
        @else
            <div class="es-vazio">
                <p>{{ $feitos->isEmpty() ? 'Nenhum atendimento agendado para hoje.' : 'Todos os atendimentos de hoje já foram resolvidos.' }}</p>
                <a href="{{ $urlNovo }}" wire:navigate class="es-botao es-botao-rose">Novo atendimento</a>
            </div>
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
                        @elseif ($vende && $a->status === \App\Domain\Atendimentos\StatusAtendimento::Realizado)
                            <a href="{{ $urlCobrar($a) }}" wire:navigate class="es-botao es-botao-salvia">Cobrar</a>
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
</x-filament-widgets::widget>
