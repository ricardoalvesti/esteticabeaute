<x-filament-panels::page>
    <style>
        .ag { display: grid; gap: 1rem; grid-template-columns: 1fr; }
        @media (min-width: 1024px) { .ag { grid-template-columns: 17rem 1fr; align-items: start; } }
        .ag-card { background: #fff; border: 1px solid rgb(0 0 0 / .08); border-radius: 1rem; padding: .9rem; }
        .dark .ag-card { background: rgb(255 255 255 / .04); border-color: rgb(255 255 255 / .1); }
        .ag-cab { display: flex; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .5rem; }
        .ag-cab strong { text-transform: capitalize; font-size: .95rem; }
        .ag-btn { min-height: 44px; min-width: 44px; display: inline-grid; place-items: center; padding: 0 .8rem; border-radius: .6rem; border: 1px solid rgb(0 0 0 / .12); background: transparent; font-size: .85rem; font-weight: 600; cursor: pointer; }
        .dark .ag-btn { border-color: rgb(255 255 255 / .2); }
        .ag-btn.on { background: rgb(var(--primary-600)); color: #fff; border-color: transparent; }
        .ag-cal { display: grid; grid-template-columns: repeat(7, 1fr); gap: 2px; text-align: center; }
        .ag-cal .sem { font-size: .7rem; opacity: .6; padding: .2rem 0; }
        .ag-dia { min-height: 44px; border-radius: .6rem; border: 0; background: transparent; cursor: pointer; font-size: .85rem; position: relative; display: grid; place-items: center; }
        .ag-dia:hover { background: rgb(0 0 0 / .05); }
        .ag-dia.fora { opacity: .35; }
        .ag-dia.hoje { font-weight: 700; box-shadow: inset 0 0 0 2px rgb(var(--primary-600)); }
        .ag-dia.sel { background: rgb(var(--primary-600)); color: #fff; }
        .ag-dia i { position: absolute; bottom: 5px; left: 50%; width: 5px; height: 5px; margin-left: -2.5px; border-radius: 50%; background: rgb(var(--primary-600)); }
        .ag-dia.sel i { background: #fff; }
        .ag-barra { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: .75rem; }
        .ag-barra .titulo { font-weight: 700; text-transform: capitalize; flex: 1; min-width: 10rem; }
        .ag-grade { display: grid; position: relative; overflow-x: auto; }
        .ag-horas { position: relative; }
        .ag-hora { position: absolute; left: 0; right: 0; font-size: .7rem; opacity: .6; transform: translateY(-.5em); }
        .ag-col { position: relative; border-left: 1px solid rgb(0 0 0 / .08); min-width: 7rem; }
        .dark .ag-col { border-color: rgb(255 255 255 / .1); }
        .ag-col-cab { text-align: center; font-size: .8rem; font-weight: 600; padding: .3rem 0; text-transform: capitalize; }
        .ag-col-cab.hoje { color: rgb(var(--primary-600)); }
        .ag-linha { position: absolute; left: 0; right: 0; border-top: 1px solid rgb(0 0 0 / .06); }
        .dark .ag-linha { border-color: rgb(255 255 255 / .08); }
        .ag-slot { position: absolute; left: 0; right: 0; background: transparent; border: 0; cursor: pointer; }
        .ag-slot:hover { background: rgb(var(--primary-600) / .08); }
        .ag-agora { position: absolute; left: 0; right: 0; border-top: 2px solid #d9534f; z-index: 3; pointer-events: none; }
        .ag-ev { position: absolute; z-index: 2; border-radius: .5rem; padding: .25rem .4rem; font-size: .75rem; line-height: 1.2; overflow: hidden; border-left: 4px solid; text-align: left; cursor: pointer; background: #eef2ff; color: #1e2a4a; border-color: #6366f1; }
        .ag-ev b { display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ag-ev.confirmado { background: #e3f6ec; border-color: #1f9d63; color: #0f3d27; }
        .ag-ev.pediu { background: #fff1d6; border-color: #e09b00; color: #5a3d00; }
        .ag-ev.ok { background: #e6e9ee; border-color: #6b7380; color: #2b3038; }
        .ag-ev.faltou { background: #fde4e4; border-color: #d9534f; color: #5a1b1b; }
        .ag-ev.cancelado { background: #f1f1f1; border-color: #aaa; color: #666; text-decoration: line-through; }
        .ag-leg { display: flex; flex-wrap: wrap; gap: .75rem; font-size: .75rem; margin-top: .75rem; }
        .ag-leg span::before { content: ''; display: inline-block; width: .7rem; height: .7rem; border-radius: 3px; margin-right: .3rem; vertical-align: -1px; background: var(--c); }
    </style>

    @php
        $nomeDia = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
        $totalH = $h1 - $h0;
        $altura = $totalH * $px;
    @endphp

    <div class="ag" wire:poll.60s>
        {{-- Calendário do mês --}}
        <div class="ag-card">
            <div class="ag-cab">
                <button type="button" class="ag-btn" wire:click="mudarMes(-1)" aria-label="Mês anterior">‹</button>
                <strong>{{ $mesRotulo }}</strong>
                <button type="button" class="ag-btn" wire:click="mudarMes(1)" aria-label="Próximo mês">›</button>
            </div>
            <div class="ag-cal">
                @foreach ($nomesSemana as $n)
                    <div class="sem">{{ $n }}</div>
                @endforeach
                @foreach ($semanaCal as $linha)
                    @foreach ($linha as $d)
                        <button type="button" wire:click="irPara('{{ $d['data'] }}')" @class(['ag-dia', 'fora' => $d['fora'], 'hoje' => $d['hoje'], 'sel' => $d['sel']])
                                aria-label="{{ $d['dia'] }}: {{ $d['n'] }} atendimento(s)">
                            {{ $d['dia'] }}@if ($d['n'] > 0)<i></i>@endif
                        </button>
                    @endforeach
                @endforeach
            </div>
            <div style="margin-top:.75rem; display:flex; gap:.5rem; flex-wrap:wrap">
                <button type="button" class="ag-btn" wire:click="hoje">Hoje</button>
                <a class="ag-btn" href="{{ $this->urlLista() }}" wire:navigate>Ver em lista</a>
            </div>

            @if ($profissionais->count() > 1)
                <div style="margin-top:.9rem">
                    <label style="font-size:.75rem; opacity:.7" for="ag-prof">Profissional</label>
                    <select id="ag-prof" wire:change="filtrar($event.target.value ? parseInt($event.target.value) : null)" style="width:100%; min-height:44px; border-radius:.6rem; border:1px solid rgb(0 0 0 / .15); padding:0 .5rem; background:transparent">
                        <option value="">Todos</option>
                        @foreach ($profissionais as $id => $nome)
                            <option value="{{ $id }}" @selected($profissional === $id)>{{ $nome }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>

        {{-- Dia / semana --}}
        <div class="ag-card">
            <div class="ag-barra">
                <button type="button" class="ag-btn" wire:click="anterior" aria-label="Anterior">‹</button>
                <button type="button" class="ag-btn" wire:click="proximo" aria-label="Próximo">›</button>
                <span class="titulo">{{ $tituloPeriodo }} <small style="font-weight:400; opacity:.6">· {{ $totalPeriodo }} atendimento(s)</small></span>
                <button type="button" @class(['ag-btn', 'on' => $modo === 'dia']) wire:click="definirModo('dia')">Dia</button>
                <button type="button" @class(['ag-btn', 'on' => $modo === 'semana']) wire:click="definirModo('semana')">Semana</button>
                <button type="button" class="ag-btn on" wire:click="mountAction('novo')">+ Novo</button>
            </div>

            <div class="ag-grade" style="grid-template-columns: 3rem repeat({{ $dias->count() }}, minmax(0, 1fr));">
                <div>
                    <div class="ag-col-cab">&nbsp;</div>
                    <div class="ag-horas" style="height: {{ $altura }}px">
                        @for ($h = $h0; $h < $h1; $h++)
                            <div class="ag-hora" style="top: {{ ($h - $h0) * $px }}px">{{ sprintf('%02d', $h) }}h</div>
                        @endfor
                    </div>
                </div>

                @foreach ($dias as $dia)
                    @php($dataStr = $dia->toDateString())
                    <div class="ag-col">
                        <div @class(['ag-col-cab', 'hoje' => $dia->isSameDay($hoje)])>{{ $modo === 'semana' ? $nomeDia[$dia->dayOfWeek].' '.$dia->format('d') : $dia->format('d/m') }}</div>
                        <div style="position:relative; height: {{ $altura }}px">
                            @for ($h = $h0; $h < $h1; $h++)
                                <div class="ag-linha" style="top: {{ ($h - $h0) * $px }}px"></div>
                                <button type="button" class="ag-slot" style="top: {{ ($h - $h0) * $px }}px; height: {{ $px / 2 }}px" wire:click="novoNoHorario('{{ $dataStr }}', {{ $h }}, 0)" aria-label="Novo atendimento às {{ $h }}:00"></button>
                                <button type="button" class="ag-slot" style="top: {{ ($h - $h0) * $px + $px / 2 }}px; height: {{ $px / 2 }}px" wire:click="novoNoHorario('{{ $dataStr }}', {{ $h }}, 30)" aria-label="Novo atendimento às {{ $h }}:30"></button>
                            @endfor

                            @if ($dia->isSameDay($hoje) && $agoraTopo !== null)
                                <div class="ag-agora" style="top: {{ $agoraTopo }}px"></div>
                            @endif

                            @foreach ($eventos->where('dia', $dataStr) as $e)
                                @php($a = $e['a'])
                                <div class="ag-ev {{ $e['classe'] }}" style="top: {{ $e['topo'] }}px; height: {{ $e['altura'] }}px; left: calc({{ $e['esq'] }}% + 2px); width: calc({{ $e['larg'] }}% - 4px)"
                                     x-data="{ menu: false }" x-on:click="menu = !menu" x-on:click.outside="menu = false">
                                    <b>{{ $a->data_hora->format('H:i') }} {{ $a->paciente?->nome }}</b>
                                    <span>{{ $a->procedimento?->nome }}</span>
                                    <div x-show="menu" x-cloak x-on:click.stop style="position:absolute; left:0; top:100%; z-index:10; min-width:11rem; background:#fff; color:#222; border:1px solid rgb(0 0 0 / .15); border-radius:.6rem; box-shadow:0 8px 24px rgb(0 0 0 / .18); padding:.25rem">
                                        <a href="{{ \App\Filament\Clinica\Resources\Pacientes\PacienteResource::getUrl('view', ['record' => $a->paciente_id]) }}" class="ag-btn" style="display:flex; border:0; justify-content:flex-start; width:100%">Abrir paciente</a>
                                        @if (\App\Filament\Clinica\Resources\Fichas\FichaResource::canAccess() && in_array($a->status, [\App\Domain\Atendimentos\StatusAtendimento::Agendado, \App\Domain\Atendimentos\StatusAtendimento::Realizado], true))
                                            <a href="{{ \App\Filament\Clinica\Resources\Fichas\FichaResource::urlDoAtendimento($a->id) }}" class="ag-btn" style="display:flex; border:0; justify-content:flex-start; width:100%">{{ \App\Filament\Clinica\Resources\Fichas\FichaResource::fichaDoAtendimento($a->id) ? 'Continuar ficha de anamnese' : 'Iniciar ficha de anamnese' }}</a>
                                        @endif
                                        @include('filament.whatsapp.botao-agenda', ['atendimento' => $a])
                                        @if ($a->status === \App\Domain\Atendimentos\StatusAtendimento::Agendado)
                                            <button type="button" class="ag-btn" style="display:flex; border:0; justify-content:flex-start; width:100%" wire:click="marcar({{ $a->id }}, 'realizado')">✔ Realizado</button>
                                            <button type="button" class="ag-btn" style="display:flex; border:0; justify-content:flex-start; width:100%" wire:click="marcar({{ $a->id }}, 'faltou')">✖ Faltou</button>
                                            <button type="button" class="ag-btn" style="display:flex; border:0; justify-content:flex-start; width:100%" wire:click="marcar({{ $a->id }}, 'cancelado')">Cancelar</button>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="ag-leg">
                <span style="--c:#6366f1">Agendado</span>
                <span style="--c:#1f9d63">Confirmado</span>
                <span style="--c:#e09b00">Pediu para remarcar</span>
                <span style="--c:#6b7380">Realizado</span>
                <span style="--c:#d9534f">Faltou</span>
            </div>
            <p style="font-size:.75rem; opacity:.65; margin-top:.5rem">Toque num horário vazio para marcar um atendimento.</p>
        </div>
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
