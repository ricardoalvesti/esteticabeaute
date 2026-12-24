@php
    use App\Domain\Relatorios\TipoColuna;

    $corDoSelo = fn (string $texto) => match ($texto) {
        'Pago', 'Ativo' => 'es-rel-ok',
        'Em aberto', 'A vencer', 'A combinar' => 'es-rel-atencao',
        'Não cobrado', 'Vencida', 'Vencido', 'Atrasado', 'Faltou' => 'es-rel-alerta',
        default => '',
    };
@endphp
<x-filament-panels::page>
    <div class="es-rel">
        <nav class="es-cartao es-rel-lista" aria-label="Relatórios">
            @foreach ($grupos as $assunto => $relatorios)
                <h2>{{ $assunto }}</h2>
                @foreach ($relatorios as $item)
                    <button type="button" wire:click="$set('r', '{{ $item->value }}')" @if ($item === $atual) aria-current="page" @endif>
                        <x-filament::icon :icon="$item->definicao()->icone()" />
                        <span>{{ $item->definicao()->titulo() }}</span>
                    </button>
                @endforeach
            @endforeach
        </nav>

        <div class="es-rel-corpo">
            <label class="es-rel-troca">
                Relatório
                <select x-on:change="$wire.set('r', $event.target.value)">
                    @foreach ($grupos as $assunto => $relatorios)
                        <optgroup label="{{ $assunto }}">
                            @foreach ($relatorios as $item)
                                <option value="{{ $item->value }}" @selected($item === $atual)>{{ $item->definicao()->titulo() }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>

            <header class="es-rel-cab">
                <div>
                    <h1>{{ $definicao->titulo() }}</h1>
                    <p>{{ $definicao->descricao() }}</p>
                </div>
                <div class="es-rel-baixar" x-data="{ aberto: false }" x-on:keydown.escape="aberto = false; $refs.botao.focus()" x-on:click.outside="aberto = false">
                    <button type="button" class="es-botao es-botao-pri" x-ref="botao" x-on:click="aberto = ! aberto" x-bind:aria-expanded="aberto" aria-controls="es-rel-formatos">
                        <x-filament::icon icon="heroicon-o-arrow-down-tray" />
                        <span wire:loading.remove wire:target="baixar">Baixar</span>
                        <span wire:loading wire:target="baixar">Gerando…</span>
                    </button>
                    <div id="es-rel-formatos" class="es-rel-formatos" x-show="aberto" x-cloak>
                        @foreach (['pdf' => ['PDF', 'Para imprimir ou enviar'], 'xlsx' => ['Excel', 'Para somar e filtrar'], 'csv' => ['CSV', 'Para o contador ou outro sistema']] as $formato => [$nome, $dica])
                            <button type="button" wire:click="baixar('{{ $formato }}')" wire:loading.attr="disabled" x-on:click="aberto = false"><strong>{{ $nome }}</strong><small>{{ $dica }}</small></button>
                        @endforeach
                        <label><input type="checkbox" wire:model="iniciais"> Só as iniciais dos pacientes</label>
                    </div>
                </div>
            </header>

            <div class="es-rel-filtros">
                @if ($definicao->usaPeriodo())
                    <div class="es-rel-periodos" role="group" aria-label="Período">
                        @foreach ($this::PERIODOS as $chave => $nome)
                            <button type="button" wire:click="$set('periodo', '{{ $chave }}')" aria-pressed="{{ $periodo === $chave ? 'true' : 'false' }}">{{ $nome }}</button>
                        @endforeach
                    </div>
                    @if ($periodo === 'datas')
                        <label>De <input type="date" wire:model.live.debounce.600ms="de"></label>
                        <label>Até <input type="date" wire:model.live.debounce.600ms="ate"></label>
                    @endif
                @endif
                @if ($equipe)
                    <select wire:model.live="profissional" aria-label="Profissional">
                        <option value="">Toda a equipe</option>
                        @foreach ($equipe as $id => $nome)
                            <option value="{{ $id }}">{{ $nome }}</option>
                        @endforeach
                    </select>
                @endif
                <input type="search" wire:model.live.debounce.400ms="busca" placeholder="Buscar" aria-label="Buscar no relatório">
            </div>

            <div wire:loading.class="es-rel-carregando" wire:target="r, periodo, de, ate, profissional, busca, irPara" aria-live="polite">
                @if ($definicao->usaPeriodo())
                    <p class="es-rel-nota">{{ $textoPeriodo }}@if ($cortado). O relatório mostra no máximo 12 meses.@endif</p>
                @endif

                <section class="es-cartao es-rel-resumo">
                    @foreach ($dados->resumo as [$rotulo, $valor])
                        <div><strong>{{ $valor }}</strong><span>{{ $rotulo }}</span></div>
                    @endforeach
                </section>

                <section class="es-cartao es-rel-tabela">
                    @if ($linhas->isEmpty())
                        <p class="es-vazio-texto">{{ $vazio }}</p>
                    @else
                        <table>
                            <thead>
                                <tr>
                                    @foreach ($dados->colunas as $c)
                                        <th scope="col" @class(['es-rel-n' => $c->tipo->aDireita()])>{{ $c->titulo }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($linhas as $linha)
                                    <tr data-linha>
                                        @foreach ($dados->colunas as $c)
                                            @php($valor = $linha[$c->chave] ?? null)
                                            <td data-l="{{ $c->titulo }}" @class(['es-rel-n' => $c->tipo->aDireita(), 'es-rel-forte' => $loop->first, 'es-rel-larga' => $c->tipo->soNaTela(), 'es-rel-some' => $valor === null && ! $c->tipo->soNaTela()])>
                                                @switch($c->tipo)
                                                    @case(TipoColuna::Selo)
                                                        <span class="es-rel-selo {{ $corDoSelo($valor) }}">{{ $valor }}</span>
                                                        @break
                                                    @case(TipoColuna::Barra)
                                                        <span class="es-rel-barra" style="width: {{ $valor }}%" aria-hidden="true"></span>
                                                        @break
                                                    @case(TipoColuna::WhatsApp)
                                                        @if ($valor)
                                                            <a class="es-botao es-botao-zap" href="{{ $valor }}" target="_blank" rel="noopener">WhatsApp</a>
                                                        @else
                                                            <small>Sem telefone</small>
                                                        @endif
                                                        @break
                                                    @default
                                                        {{ $c->texto($valor) }}
                                                @endswitch
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                            @if ($totais)
                                <tfoot>
                                    <tr>
                                        @foreach ($dados->colunas as $c)
                                            <td data-l="{{ $c->titulo }}" @class(['es-rel-n' => $c->tipo->aDireita(), 'es-rel-forte' => $loop->first, 'es-rel-some' => ! $loop->first && ! $c->soma])>{{ $loop->first ? 'Total' : $c->texto($totais[$c->chave] ?? null) }}</td>
                                        @endforeach
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    @endif

                    @if ($paginas > 1)
                        <div class="es-rel-paginas">
                            <button type="button" class="es-botao" wire:click="irPara({{ $pagina - 1 }})" @disabled($pagina === 1)>Anterior</button>
                            <span>Página {{ $pagina }} de {{ $paginas }}</span>
                            <button type="button" class="es-botao" wire:click="irPara({{ $pagina + 1 }})" @disabled($pagina === $paginas)>Próxima</button>
                        </div>
                    @endif
                </section>

                @if ($dados->nota)
                    <p class="es-rel-nota">{{ $dados->nota }}</p>
                @endif
            </div>
        </div>
    </div>
</x-filament-panels::page>
