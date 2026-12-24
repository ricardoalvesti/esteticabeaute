{{--
    Menu flutuante do computador (layout Véu). Os itens saem da navegação do painel, então respeitam as permissões.
    Na clínica, as telas do dia a dia ficam à mostra e as demais abrem por grupo, com os mesmos nomes de sempre.
--}}
@php
    use App\Filament\Clinica\Pages\Agenda;
    use App\Filament\Clinica\Pages\Ajuda;
    use App\Filament\Clinica\Pages\Relatorios;
    use App\Filament\Clinica\Resources\Aplicacao\MapaAplicacaoResource;
    use App\Filament\Clinica\Resources\Atendimentos\AtendimentoResource;
    use App\Filament\Clinica\Resources\Fichas\FichaResource;
    use App\Filament\Clinica\Resources\Pacientes\PacienteResource;

    $plataforma = $plataforma ?? false;
    $logado = filament()->auth()->check();
    $diretos = [];
    $menus = [];

    if ($logado) {
        $porUrl = [];

        foreach (filament()->getNavigation() as $grupo) {
            $itens = collect($grupo->getItems());
            $itens->each(function ($i) use (&$porUrl) { $porUrl[$i->getUrl()] = $i; });

            // Item sem grupo (Início) ou grupo de um item só: vai direto na barra.
            if (! $grupo->getLabel() || $itens->count() === 1) {
                // Relatórios entra logo abaixo, depois das telas do dia a dia.
                $itens->reject(fn ($i) => ! $plataforma && $i->getUrl() === Relatorios::getUrl())
                    ->each(function ($i) use (&$diretos) { $diretos[] = [$i->getLabel(), $i]; });

                continue;
            }

            // Administração divide o painel com Cadastros, para a barra caber em telas menores.
            $chave = $grupo->getLabel() === 'Administração' && isset($menus['Cadastros']) ? 'Cadastros' : $grupo->getLabel();
            $menus[$chave][$grupo->getLabel()] = $itens;
        }

        if (! $plataforma) {
            foreach ([
                'Agenda' => Agenda::getUrl(),
                'Pacientes' => PacienteResource::getUrl('index'),
                'Fichas' => FichaResource::getUrl('index'),
                'Mapa' => MapaAplicacaoResource::getUrl('index'),
                'Relatórios' => Relatorios::getUrl(),
            ] as $rotulo => $url) {
                if (isset($porUrl[$url])) {
                    $diretos[] = [$rotulo, $porUrl[$url]];
                }
            }
        }
    }

    $urlsDiretas = collect($diretos)->map(fn ($d) => $d[1]->getUrl());
    $icones = ['Atendimento' => 'heroicon-o-squares-2x2', 'Financeiro' => 'heroicon-o-banknotes', 'Cadastros' => 'heroicon-o-adjustments-horizontal'];
@endphp
@if ($logado)
    <nav class="es-dock" aria-label="Menu principal" x-data="{ aberto: null }"
         x-on:keydown.escape.window="if (aberto) { $refs[aberto]?.focus(); aberto = null }" x-on:click.outside="aberto = null">
        @foreach ($diretos as [$rotulo, $item])
            <a href="{{ $item->getUrl() }}" wire:navigate @class(['es-dock-item', 'ativo' => $item->isActive()]) @if ($item->isActive()) aria-current="page" @endif>
                <x-filament::icon :icon="$item->getIcon()" />
                <span>{{ $rotulo }}</span>
            </a>
        @endforeach

        @foreach ($menus as $nome => $secoes)
            @php
                $ref = 'menu'.$loop->index;
                $todos = collect($secoes)->flatten(1);
                $ativo = $todos->contains(fn ($i) => $i->isActive() && ! $urlsDiretas->contains($i->getUrl()));
                $avisos = $todos->contains(fn ($i) => filled($i->getBadge()));
            @endphp
            <div class="es-dock-grupo">
                <button type="button" x-ref="{{ $ref }}" @class(['es-dock-item', 'ativo' => $ativo]) aria-controls="es-dock-{{ $ref }}" aria-expanded="false"
                        x-bind:aria-expanded="aberto === '{{ $ref }}'" x-on:click="aberto = aberto === '{{ $ref }}' ? null : '{{ $ref }}'">
                    <x-filament::icon :icon="$icones[$nome] ?? 'heroicon-o-squares-2x2'" />
                    <span>{{ $nome }}</span>
                    @if ($avisos)<i class="es-dock-aviso"><span class="fi-sr-only">há itens novos</span></i>@endif
                </button>
                <div id="es-dock-{{ $ref }}" @class(['es-dock-painel', 'es-dock-painel-largo' => $todos->count() > 7]) x-show="aberto === '{{ $ref }}'" x-cloak x-transition.opacity.duration.120ms>
                    @foreach ($secoes as $titulo => $itens)
                        <div>
                            <p>{{ $titulo }}</p>
                            <ul>
                                @foreach ($itens as $item)
                                    <li>
                                        <a href="{{ $item->getUrl() }}" wire:navigate @class(['ativo' => $item->isActive()]) @if ($item->isActive()) aria-current="page" @endif>
                                            <x-filament::icon :icon="$item->getIcon()" />
                                            <span>{{ $item->getLabel() }}</span>
                                            @if (filled($item->getBadge()))<b>{{ $item->getBadge() }}</b>@endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        @unless ($plataforma)
            <a href="{{ Ajuda::getUrl() }}" wire:navigate @class(['es-dock-item', 'ativo' => request()->routeIs('filament.clinica.pages.ajuda')])>
                <x-filament::icon icon="heroicon-o-question-mark-circle" />
                <span>Ajuda</span>
            </a>
            <a href="{{ AtendimentoResource::getUrl('create') }}" wire:navigate class="es-dock-item es-dock-novo" aria-label="Novo atendimento" title="Novo atendimento">
                <x-filament::icon icon="heroicon-o-plus" />
                <span>Novo</span>
            </a>
        @endunless
    </nav>
@endif
