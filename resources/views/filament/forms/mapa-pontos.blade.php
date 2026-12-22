@php
    use App\Domain\Aplicacao\RostoAnatomico as R;

    $caminho = $getStatePath();
    $base = preg_replace('/pontos$/', '', $caminho);
    $desenho = $desenho ?? 'foto';
    $foto = $desenho !== 'vetor';
    $conjunto = $foto ? 'foto' : ($conjunto ?? 'padrao');
    $unidade = $unidade ?? 'U';
    $emMl = $unidade === 'mL';
    $soMarcas = $unidade === 'frasco';
    $rastreioPadrao = $rastreioPadrao ?? true;
    // Instrumento fixo do modelo ('A' agulha, 'C' cânula) ou vazio quando a escolha é por região.
    $instrFixo = match ($instrumento ?? 'ambos') { 'agulha' => 'A', 'canula' => 'C', default => '' };
    $trocarUnidade = $trocarUnidade ?? false;
    $vistas = $foto ? ['f' => 'Frente'] : R::VISTAS;
    $zonas = collect(['f', 'm'])->mapWithKeys(fn ($s) => [$s => collect(array_keys($vistas))->mapWithKeys(fn ($v) => [$v => R::zonas($v, $conjunto, $s)])->all()])->all();
    // Em mL a tabela tem mais colunas: ocupa a largura toda. Em sessões não há tabela.
    $colunas = ($emMl || $soMarcas) ? 1 : 2;
    $campo = 'min-h-11 w-full rounded-lg border border-gray-300 bg-white px-2 text-sm dark:border-white/20 dark:bg-white/5';
    $botao = 'min-h-11 min-w-11 px-4 text-sm font-medium';
    $pedeFundo = $pedeFundo ?? false;
    $fundoUrl = $fundoUrl ?? null;
    $permiteDesenho = ($permiteDesenho ?? false) && $foto;
    $permiteFotos = $permiteFotos ?? false;
    $semMapa = $semMapa ?? false;
    $fotosSalvasMapa = $fotosSalvasMapa ?? [];
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        wire:key="mapa-{{ $caminho }}-{{ $unidade }}-{{ $semMapa ? 'sem' : 'com' }}"
        x-data="{
            pontos: $wire.$entangle('{{ $caminho }}'),
            sexo: $wire.$entangle('{{ $base }}sexo'),
            @if ($permiteDesenho) tracos: $wire.$entangle('{{ $base }}tracos'), @else tracos: [], @endif
            modo: 'pontos',
            riscando: null,
            fundoPaciente: @js($pedeFundo),
            rastreio: $wire.$entangle('{{ $base }}rastreio'),
            numeros: false,
            ampliar: false,
            sel: null,
            padrao: {{ $emMl ? 0.1 : ($soMarcas ? 0 : 1) }},
            outro: false,
            unidade: @js($unidade),
            zonas: @js($zonas),
            regioes: @js(R::regioes($conjunto)),
            vistas: @js($vistas),
            cores: @js(R::coresUnidades()),
            init() { if (!this.sexo) this.sexo = 'f'; },
            s() { return this.sexo === 'm' ? 'm' : 'f'; },
            cor(u) { return this.unidade !== 'U' ? '{{ R::COR_UNICA }}' : (this.cores[String(Number(u))] || '{{ R::COR_OUTRO }}'); },
            lista() { return Array.isArray(this.pontos) ? this.pontos : []; },
            mapa(chave) { return (this.rastreio && this.rastreio[chave]) || {}; },
            definir(chave, r, valor) { this.rastreio = { ...(this.rastreio || {}), [chave]: { ...this.mapa(chave), [r]: valor } }; },
            instrFixo: @js($instrFixo),
            instr(r) { if (this.instrFixo) return this.linhas().find(l => String(l.r) === String(r))?.tem ? this.instrFixo : ''; return this.mapa('instr')[r] || ''; },
            setInstr(r, valor) {
                if (this.instrFixo) return;
                const m = { ...this.mapa('instr') };
                if (m[r] === valor) delete m[r]; else m[r] = valor;
                this.rastreio = { ...(this.rastreio || {}), instr: m };
            },
            extras() { const e = Object.values((this.rastreio && this.rastreio.extras) || {}); return [0, 1].map(i => ({ nome: '', produto: '', qtd: '', plano: '', instr: '', ...(e[i] || {}) })); },
            setExtra(i, campo, valor) { const e = this.extras(); e[i] = { ...e[i], [campo]: valor }; this.rastreio = { ...(this.rastreio || {}), extras: e }; },
            etiquetas() { const e = (this.rastreio && this.rastreio.etiquetas) || []; return [0, 1, 2, 3].map(i => e[i] || { produto: '', lote: '', validade: '' }); },
            setEtiqueta(i, campo, valor) {
                const e = this.etiquetas(); e[i] = { ...e[i], [campo]: valor };
                this.rastreio = { ...(this.rastreio || {}), etiquetas: e };
            },
            mostraRastreio() { return (this.rastreio && this.rastreio.mostrar) ?? {{ $rastreioPadrao ? 'true' : 'false' }}; },
            ligarRastreio(sim) { this.rastreio = { ...(this.rastreio || {}), mostrar: sim };{{ $emMl ? ' $wire.$refresh();' : '' }} },
            trocarUnidade(nova) {
                if (nova === this.unidade) return;
                const preenchido = this.lista().length || this.extras().some(e => this.numero(e.qtd) > 0);
                if (preenchido && !confirm('Trocar para ' + nova + '? Os pontos ficam no lugar e as quantidades voltam a zero.')) return;
                this.pontos = this.lista().map(p => ({ ...p, u: 0 }));
                if (this.rastreio && this.rastreio.extras) this.rastreio = { ...this.rastreio, extras: this.extras().map(e => ({ ...e, qtd: '' })) };
                this.sel = null;
                $wire.$set('{{ $base }}unidade', nova);
            },
            regiaoPerto(v, x, y) {
                let melhor = 1, menor = Infinity;
                for (const [r, zx, zy] of this.zonas[this.s()][v]) { const d = (zx - x) ** 2 + (zy - y) ** 2; if (d < menor) { menor = d; melhor = r; } }
                return melhor;
            },
            numero(v) { return parseFloat(String(v ?? '').replace(',', '.')) || 0; },
            ponto(e) {
                const svg = e.currentTarget;
                const pt = svg.createSVGPoint(); pt.x = e.clientX; pt.y = e.clientY;
                const q = pt.matrixTransform(svg.getScreenCTM().inverse());
                return [Math.round(q.x * 10) / 10, Math.round(q.y * 10) / 10];
            },
            listaTracos() { return Array.isArray(this.tracos) ? this.tracos : []; },
            comecarTraco(e) { if (this.modo !== 'desenho') return; e.preventDefault(); e.currentTarget.setPointerCapture?.(e.pointerId); this.riscando = [this.ponto(e)]; },
            moverTraco(e) { if (this.modo !== 'desenho' || !this.riscando) return; const p = this.ponto(e); const u = this.riscando[this.riscando.length - 1]; if ((p[0] - u[0]) ** 2 + (p[1] - u[1]) ** 2 >= 1.2) this.riscando.push(p); },
            terminarTraco() { if (!this.riscando) return; if (this.riscando.length > 1 && this.listaTracos().length < 40) this.tracos = [...this.listaTracos(), this.riscando]; this.riscando = null; },
            desfazerTraco() { this.tracos = this.listaTracos().slice(0, -1); },
            limparTracos() { if (confirm('Apagar o desenho?')) this.tracos = []; },
            caminho() { return [...this.listaTracos(), ...(this.riscando ? [this.riscando] : [])].filter(t => t.length > 1).map(t => 'M' + t.map(p => p[0] + ' ' + p[1]).join(' L')).join(' '); },
            tocar(e, v) {
                if (this.modo === 'desenho') return;
                if (this.lista().length >= 60) return;
                const svg = e.currentTarget;
                const pt = svg.createSVGPoint(); pt.x = e.clientX; pt.y = e.clientY;
                const q = pt.matrixTransform(svg.getScreenCTM().inverse());
                const x = Math.round(q.x * 10) / 10, y = Math.round(q.y * 10) / 10;
                const r = this.regiaoPerto(v, x, y);
                const p = { id: String(Date.now()) + Math.floor(Math.random() * 1000), v, x, y, r, u: this.numero(this.padrao), nome: this.regioes[r] };
                this.pontos = [...this.lista(), p];
                // Na foto do paciente a região automática é aproximada: já abre o ponto para conferir a região.
                this.sel = this.fundoPaciente ? p.id : null;
            },
            atual() { return this.lista().find(p => p.id === this.sel) || null; },
            mudar(campo, valor) {
                this.pontos = this.lista().map(p => p.id === this.sel ? { ...p, [campo]: campo === 'u' ? this.numero(valor) : valor } : p);
            },
            passo(d) { const a = this.atual(); if (!a) return; this.mudar('u', Math.max(0, Math.round((Number(a.u) + d) * 100) / 100)); },
            remover() { this.pontos = this.lista().filter(p => p.id !== this.sel); this.sel = null; },
            espelhar() {
                const a = this.atual(); if (!a || this.lista().length >= 60) return;
                const v = a.v === 'd' ? 'e' : (a.v === 'e' ? 'd' : 'f');
                const n = { ...a, id: String(Date.now()) + Math.floor(Math.random() * 1000), v, x: Math.round((200 - a.x) * 10) / 10 };
                this.pontos = [...this.lista(), n]; this.sel = n.id;
            },
            limpar() { if (confirm('Apagar todos os pontos do mapa?')) { this.pontos = []; this.sel = null; } },
            total() { return this.lista().reduce((s, p) => s + (Number(p.u) || 0), 0) + {{ $foto && ! $soMarcas ? 'this.extras().reduce((s, e) => s + this.numero(e.qtd), 0)' : '0' }}; },
            lado(p) {
                if ({{ $foto ? 'true' : 'false' }} && Math.abs(p.x - 100) <= 3) return 'C';
                return p.v === 'd' ? 'D' : (p.v === 'e' ? 'E' : (p.x < 100 ? 'D' : 'E'));
            },
            linhas() {
                return Object.entries(this.regioes).map(([r, nome]) => {
                    const ps = this.lista().filter(p => Number(p.r) === Number(r));
                    const soma = l => ps.filter(p => this.lado(p) === l).reduce((s, p) => s + (Number(p.u) || 0), 0);
                    return { r, nome, d: soma('D'), e: soma('E'), c: soma('C'), tem: ps.length > 0 };
                });
            },
            quantidade(l) {
                if (!l.tem) return '';
                const lados = l.d + l.e > 0 ? this.fmt(l.d) + ' / ' + this.fmt(l.e) : '';
                const centro = l.c > 0 ? this.fmt(l.c) + ' centro' : '';
                return [lados, centro].filter(Boolean).join(' + ');
            },
            fmt(n, c = 2) { return Number(n).toLocaleString('pt-BR', { maximumFractionDigits: c }); },
            conc() {
                const u = this.numero($wire.data?.frasco_unidades);
                const ml = this.numero($wire.data?.diluente_ml);
                return u > 0 && ml > 0 ? u / ml : 0;
            },
        }"
        class="space-y-4"
    >
        @if ($semMapa)
            <div class="space-y-2 rounded-xl border-2 border-dashed border-gray-300 p-6 text-center dark:border-white/20">
                <p class="font-semibold">Esta ficha está sem mapa de aplicação.</p>
                <p class="text-sm text-gray-500 dark:text-gray-400">Adicione para marcar os pontos no rosto.</p>
                <div class="flex justify-center">{{ $this->adicionarMapaAction }}</div>
            </div>
        @else
        {{-- Desenho, unidades e números --}}
        <div class="flex flex-wrap items-end gap-4">
            @if ($trocarUnidade)
            <div>
                <div class="mb-1 text-xs font-medium text-gray-500">Unidade</div>
                <div class="inline-flex overflow-hidden rounded-full border border-gray-300 dark:border-white/20" role="group" aria-label="Unidade">
                    @foreach (['U', 'mL'] as $opcao)
                        <button type="button" class="{{ $botao }} {{ $unidade === $opcao ? 'bg-primary-600 es-sobre-pri' : '' }}" aria-pressed="{{ $unidade === $opcao ? 'true' : 'false' }}" @click="trocarUnidade('{{ $opcao }}')">{{ $opcao }}</button>
                    @endforeach
                </div>
            </div>
            @endif

            @if ($escolherSexo ?? true)
            <div>
                <div class="mb-1 text-xs font-medium text-gray-500">Desenho</div>
                <div class="inline-flex overflow-hidden rounded-full border border-gray-300 dark:border-white/20" role="group" aria-label="Desenho">
                    <button type="button" class="{{ $botao }}" :class="sexo !== 'm' ? 'bg-primary-600 es-sobre-pri' : ''" @click="sexo = 'f'">Feminino</button>
                    <button type="button" class="{{ $botao }}" :class="sexo === 'm' ? 'bg-primary-600 es-sobre-pri' : ''" @click="sexo = 'm'">Masculino</button>
                </div>
            </div>
            @endif

            @if ($foto && $unidade === 'U')
                <div>
                    <div class="mb-1 text-xs font-medium text-gray-500">Unidades ao tocar</div>
                    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Unidades ao tocar">
                        @foreach (R::coresUnidades() as $u => $cor)
                            <button type="button" class="inline-flex min-h-11 items-center gap-2 rounded-full px-3 text-sm font-medium" @click="padrao = {{ $u }}; outro = false"
                                :style="(!outro && Number(padrao) === {{ $u }}) ? 'border: 2px solid currentColor' : 'border: 2px solid rgba(128,128,128,.45)'" :aria-pressed="!outro && Number(padrao) === {{ $u }}">
                                <span style="width:18px;height:18px;border-radius:50%;background:{{ $cor }};display:inline-block"></span>{{ $u }} U
                            </button>
                        @endforeach
                        <button type="button" class="inline-flex min-h-11 items-center gap-2 rounded-full px-3 text-sm font-medium" @click="outro = true"
                            :style="outro ? 'border: 2px solid currentColor' : 'border: 2px solid rgba(128,128,128,.45)'" :aria-pressed="outro">
                            <span style="width:18px;height:18px;border-radius:50%;background:{{ R::COR_OUTRO }};display:inline-block"></span>Outro
                        </button>
                        <input type="number" step="0.5" min="0.5" max="500" x-show="outro" x-model="padrao" aria-label="Outro valor em unidades" class="min-h-11 rounded-lg border border-gray-300 bg-white px-2 text-sm dark:border-white/20 dark:bg-white/5" style="width: 6rem" />
                    </div>
                </div>
            @elseif (! $soMarcas)
                <div class="flex items-center gap-2">
                    <label class="text-sm font-medium" for="padrao-unidades">{{ $emMl ? 'mL ao tocar' : 'Unidades ao tocar' }}</label>
                    <input id="padrao-unidades" type="number" step="{{ $emMl ? 0.1 : 0.5 }}" min="0" x-model="padrao" class="w-24 rounded-lg border border-gray-300 bg-white px-2 py-2 text-sm dark:border-white/20 dark:bg-white/5" />
                </div>
            @endif

            <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm font-medium">
                <input type="checkbox" x-model="numeros" class="rounded border-gray-300 text-primary-600" style="width: 22px; height: 22px">
                Mostrar números das regiões
            </label>

            <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm font-medium">
                <input type="checkbox" x-model="ampliar" class="rounded border-gray-300 text-primary-600" style="width: 22px; height: 22px">
                Ampliar rosto
            </label>

            @if ($permiteDesenho)
                <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Modo">
                    <button type="button" class="{{ $botao }} rounded-full border" :class="modo === 'pontos' ? 'border-primary-600 bg-primary-600 es-sobre-pri' : 'border-gray-300 dark:border-white/20'" @click="modo = 'pontos'" :aria-pressed="modo === 'pontos'">Marcar pontos</button>
                    <button type="button" class="{{ $botao }} rounded-full border" :class="modo === 'desenho' ? 'border-primary-600 bg-primary-600 es-sobre-pri' : 'border-gray-300 dark:border-white/20'" @click="modo = 'desenho'; sel = null" :aria-pressed="modo === 'desenho'">Desenhar área</button>
                    <button type="button" class="{{ $botao }} rounded-full border border-gray-300 dark:border-white/20" x-show="listaTracos().length" @click="desfazerTraco()">Desfazer traço</button>
                    <button type="button" class="{{ $botao }} text-gray-500 underline" x-show="listaTracos().length" @click="limparTracos()">Apagar desenho</button>
                </div>
            @endif
        </div>

        @if ($pedeFundo)
            {{-- Foto do rosto do paciente como fundo do mapa. --}}
            <div class="flex flex-wrap items-center gap-3 rounded-xl border border-dashed border-primary-300 p-3">
                <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full bg-primary-600 px-4 text-sm font-medium es-sobre-pri">
                    <x-filament::icon icon="heroicon-o-camera" class="h-5 w-5" />
                    <span>{{ $fundoUrl ? 'Trocar foto do rosto' : 'Tirar foto do rosto do paciente' }}</span>
                    <input type="file" accept="image/*" capture="user" class="sr-only" wire:model="fotoRosto">
                </label>
                <span wire:loading wire:target="fotoRosto" class="text-sm text-gray-500">Enviando…</span>
                <span class="text-sm text-gray-500">{{ $fundoUrl ? 'Os pontos ficam sobre a foto. Confira a região de cada ponto.' : 'Foto de frente, com o rosto centralizado. Até lá, o rosto padrão aparece.' }}</span>
            </div>
        @endif

        <p class="text-sm text-gray-500 dark:text-gray-400">Toque no rosto para marcar um ponto (a região é escolhida sozinha). Toque no centro de um ponto para ajustar ou remover. Para pontos bem próximos, use "Ampliar rosto".</p>

        <div @class(['grid grid-cols-1 gap-4', '2xl:grid-cols-2' => $foto && $colunas === 2]) data-mapa-colunas="{{ $colunas }}">
            <div class="space-y-4">
                {{-- Rosto --}}
                <div @class(['grid grid-cols-1 gap-3', 'sm:grid-cols-3' => ! $foto])>
                    @foreach ($vistas as $v => $rotulo)
                        <figure class="overflow-x-auto rounded-2xl bg-gray-50 p-2 text-center dark:bg-white/5">
                            <div class="relative mx-auto" :style="ampliar ? 'container-type: inline-size; width: {{ $foto ? '60rem' : '40rem' }}; max-width: none' : 'container-type: inline-size; width: 100%; max-width: {{ $foto ? '30rem' : '20rem' }}'">
                                <svg viewBox="0 0 {{ R::LARGURA }} {{ R::ALTURA }}" class="block w-full cursor-crosshair select-none rounded-xl" :style="modo === 'desenho' ? 'touch-action: none' : 'touch-action: manipulation'" role="img" aria-label="{{ $foto ? 'Rosto de frente' : $rotulo }}" @click="tocar($event, '{{ $v }}')" @pointerdown="comecarTraco($event)" @pointermove="moverTraco($event)" @pointerup="terminarTraco()" @pointerleave="terminarTraco()">
                                    @foreach (['f', 'm'] as $s)
                                        <g x-show="s() === '{{ $s }}'">
                                            @if ($foto)
                                                <image href="{{ $fundoUrl ?: asset(R::caminhoFoto($s)) }}" width="{{ R::LARGURA }}" height="{{ R::ALTURA }}" preserveAspectRatio="xMidYMid slice" />
                                            @else
                                                {!! R::desenho($v, $s, false) !!}
                                            @endif
                                            <g x-show="numeros" pointer-events="none">
                                                @foreach ($zonas[$s][$v] as [$n, $zx, $zy])
                                                    <circle cx="{{ $zx }}" cy="{{ $zy }}" r="{{ $foto ? 5.2 : 7 }}" fill="#fff" fill-opacity="{{ $foto ? '.8' : '.5' }}" stroke="#5a3f82" stroke-width=".6" stroke-dasharray="1.6 1.4"/>
                                                    <text x="{{ $zx }}" y="{{ $zy + ($foto ? 2.2 : 3) }}" font-size="{{ $foto ? 5.8 : 8 }}" text-anchor="middle" fill="#3f2a63" font-weight="700">{{ $n }}</text>
                                                @endforeach
                                            </g>
                                        </g>
                                    @endforeach
                                    @if ($permiteDesenho)
                                        <path :d="caminho()" fill="none" stroke="#7a52a3" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" stroke-opacity=".85" pointer-events="none" />
                                    @endif
                                </svg>
                                <template x-for="p in lista().filter(p => p.v === '{{ $v }}')" :key="p.id">
                                    @if ($foto)
                                        {{-- Área de toque maior que a bolinha. --}}
                                        <button type="button" @click.stop="sel = p.id" class="absolute flex items-center justify-center rounded-full"
                                            :style="`left:${p.x / {{ R::LARGURA }} * 100}%;top:${p.y / {{ R::ALTURA }} * 100}%;width:3.6%;aspect-ratio:1;transform:translate(-50%,-50%)`"
                                            :aria-label="'Ponto de ' + fmt(p.u) + ' ' + unidade + ': ' + regioes[p.r]" :title="fmt(p.u) + ' ' + (unidade === 'frasco' ? '' : unidade) + ' · ' + regioes[p.r]">
                                            <span class="block rounded-full shadow" :style="`width:80%;aspect-ratio:1;background:${cor(p.u)};border:1.5px solid #fff;box-shadow:${sel === p.id ? '0 0 0 3px #111, 0 0 0 5px #fff' : '0 0 2px rgba(0,0,0,.5)'}`"></span>
                                        </button>
                                    @else
                                        <button type="button" @click.stop="sel = p.id" class="absolute flex items-center justify-center rounded-full font-bold text-white shadow"
                                            :style="`left:${p.x / {{ R::LARGURA }} * 100}%;top:${p.y / {{ R::ALTURA }} * 100}%;width:6.5%;aspect-ratio:1;transform:translate(-50%,-50%);font-size:min(2.4cqw, 10px);background:${sel === p.id ? '#8a1f3c' : '#c13d5c'};border:2px solid ${sel === p.id ? '#f59e0b' : 'white'}`"
                                            :aria-label="'Ponto de ' + p.u + ' ' + unidade" x-text="unidade === 'frasco' ? p.r : fmt(p.u, 2)"></button>
                                    @endif
                                </template>
                            </div>
                            @unless ($foto)
                                <figcaption class="mt-1 text-sm font-semibold">{{ $rotulo }}</figcaption>
                            @endunless
                        </figure>
                    @endforeach
                </div>

                @unless ($soMarcas)
                    <div class="rounded-xl bg-primary-50 p-4 dark:bg-primary-500/10">
                        <div class="text-sm text-gray-500 dark:text-gray-400">Total</div>
                        <div class="text-2xl font-semibold"><span x-text="fmt(total())"></span> {{ $unidade }} <span class="text-sm font-normal text-gray-500">em <span x-text="lista().length"></span> <span x-text="lista().length === 1 ? 'ponto' : 'pontos'"></span></span></div>
                        <template x-if="unidade === 'U' && conc() > 0">
                            <div class="text-sm text-gray-500 dark:text-gray-400">
                                Concentração <span x-text="fmt(conc())"></span> U/mL · volume total
                                <span x-text="fmt(total() / conc(), 3)"></span> mL
                                (<span x-text="fmt(total() / conc() * 100, 1)"></span> marcas na seringa de 100)
                            </div>
                        </template>
                    </div>
                @endunless

                <template x-if="atual()">
                    <div class="space-y-3 rounded-xl border border-gray-200 p-4 dark:border-white/10">
                        <div class="text-sm font-medium">Ponto selecionado <span class="text-gray-500" x-text="'· ' + regioes[atual().r]"></span></div>
                        @unless ($soMarcas)
                            <div class="flex items-center gap-2">
                                <button type="button" class="h-11 w-11 rounded-full border border-gray-300 text-lg dark:border-white/20" @click="passo(-{{ $emMl ? 0.1 : 0.5 }})" aria-label="Menos">−</button>
                                <input type="number" step="{{ $emMl ? 0.1 : 0.5 }}" min="0" max="500" class="w-24 rounded-lg border border-gray-300 bg-white px-2 py-2 text-center dark:border-white/20 dark:bg-white/5" :value="atual().u" @input="mudar('u', $event.target.value)" aria-label="Quantidade do ponto" />
                                <button type="button" class="h-11 w-11 rounded-full border border-gray-300 text-lg dark:border-white/20" @click="passo({{ $emMl ? 0.1 : 0.5 }})" aria-label="Mais">+</button>
                                <span class="text-sm text-gray-500">{{ $emMl ? 'mL' : 'unidades' }}</span>
                            </div>
                        @endunless
                        <select class="w-full min-h-11 rounded-lg border border-gray-300 bg-white px-3 text-sm dark:border-white/20 dark:bg-white/5" :value="atual().r" @change="mudar('r', Number($event.target.value)); mudar('nome', regioes[$event.target.value])" aria-label="Região">
                            <template x-for="(nome, r) in regioes" :key="r"><option :value="r" :selected="Number(r) === Number(atual().r)" x-text="nome"></option></template>
                        </select>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="min-h-11 rounded-full border border-gray-300 px-3 text-sm dark:border-white/20" @click="espelhar()">Espelhar do outro lado</button>
                            <button type="button" class="min-h-11 rounded-full border border-danger-300 px-3 text-sm text-danger-600" @click="remover()">Remover ponto</button>
                        </div>
                    </div>
                </template>

                <button type="button" class="min-h-11 text-sm text-gray-500 underline" x-show="lista().length" @click="limpar()">Limpar mapa</button>
            </div>

            @unless ($soMarcas)
                {{-- Tabela por região --}}
                <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-white/10">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-xs uppercase text-gray-500">
                                <th class="p-2">{{ $foto ? 'Região anatômica' : 'Região' }}</th>
                                @if ($foto)<th class="p-2">Produto</th>@endif
                                <th class="p-2" title="Direita / esquerda do paciente">Quantidade<br>(dir. / esq.)</th>
                                @if ($emMl)<th class="p-2">Plano de aplicação</th>@endif
                                <th class="p-2">Agulha (A)<br>Cânula (C)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="l in linhas()" :key="l.r">
                                <tr class="border-t border-gray-100 dark:border-white/5" :class="l.tem ? 'font-medium' : ''">
                                    <td class="p-2"><span x-show="numeros" x-text="l.r + '. '"></span><span x-text="l.nome"></span></td>
                                    @if ($foto)
                                        <td class="p-1"><input type="text" maxlength="80" class="{{ $campo }}" style="min-width: 7rem" :aria-label="'Produto: ' + l.nome" :placeholder="l.tem ? ($wire.data?.produto || '') : ''" :value="mapa('produtos')[l.r] || ''" @input="definir('produtos', l.r, $event.target.value)" /></td>
                                    @endif
                                    <td class="p-2 text-center" x-text="quantidade(l)"></td>
                                    @if ($emMl)
                                        <td class="p-1"><input type="text" maxlength="60" class="{{ $campo }}" style="min-width: 8rem" :aria-label="'Plano de aplicação: ' + l.nome" :value="mapa('plano')[l.r] || ''" @input="definir('plano', l.r, $event.target.value)" /></td>
                                    @endif
                                    <td class="p-1 whitespace-nowrap">
                                        <button type="button" class="h-11 w-11 rounded-full border text-xs font-semibold" :class="instr(l.r) === 'A' ? 'border-primary-600 bg-primary-600 es-sobre-pri' : 'border-gray-300 dark:border-white/20'" @click="setInstr(l.r, 'A')" :aria-label="'Agulha: ' + l.nome">A</button>
                                        <button type="button" class="h-11 w-11 rounded-full border text-xs font-semibold" :class="instr(l.r) === 'C' ? 'border-primary-600 bg-primary-600 es-sobre-pri' : 'border-gray-300 dark:border-white/20'" @click="setInstr(l.r, 'C')" :aria-label="'Cânula: ' + l.nome">C</button>
                                    </td>
                                </tr>
                            </template>
                            @if ($foto)
                                <template x-for="i in [0, 1]" :key="'livre' + i">
                                    <tr class="border-t border-gray-100 dark:border-white/5">
                                        <td class="p-1"><input type="text" maxlength="60" placeholder="Outra região" class="{{ $campo }}" style="min-width: 7rem" aria-label="Outra região" :value="extras()[i].nome" @input="setExtra(i, 'nome', $event.target.value)" /></td>
                                        <td class="p-1"><input type="text" maxlength="80" class="{{ $campo }}" aria-label="Produto da outra região" :value="extras()[i].produto" @input="setExtra(i, 'produto', $event.target.value)" /></td>
                                        <td class="p-1"><input type="text" inputmode="decimal" class="{{ $campo }} text-center" style="min-width: 4rem" aria-label="Quantidade da outra região" :value="extras()[i].qtd || ''" @input="setExtra(i, 'qtd', $event.target.value)" /></td>
                                        @if ($emMl)
                                            <td class="p-1"><input type="text" maxlength="60" class="{{ $campo }}" aria-label="Plano de aplicação da outra região" :value="extras()[i].plano" @input="setExtra(i, 'plano', $event.target.value)" /></td>
                                        @endif
                                        <td class="p-1 whitespace-nowrap">
                                            <button type="button" class="h-11 w-11 rounded-full border text-xs font-semibold" :class="extras()[i].instr === 'A' ? 'border-primary-600 bg-primary-600 es-sobre-pri' : 'border-gray-300 dark:border-white/20'" @click="setExtra(i, 'instr', extras()[i].instr === 'A' ? '' : 'A')" aria-label="Agulha">A</button>
                                            <button type="button" class="h-11 w-11 rounded-full border text-xs font-semibold" :class="extras()[i].instr === 'C' ? 'border-primary-600 bg-primary-600 es-sobre-pri' : 'border-gray-300 dark:border-white/20'" @click="setExtra(i, 'instr', extras()[i].instr === 'C' ? '' : 'C')" aria-label="Cânula">C</button>
                                        </td>
                                    </tr>
                                </template>
                            @endif
                        </tbody>
                        <tfoot>
                            <tr class="border-t-2 border-gray-200 bg-primary-50 font-semibold dark:border-white/20 dark:bg-primary-500/10">
                                <td class="p-2" @if ($foto) colspan="2" @endif>{{ $emMl ? 'Volume total (mL)' : 'Total de unidades' }}</td>
                                <td class="p-2 text-center text-base"><span x-text="fmt(total())"></span> {{ $unidade }}</td>
                                <td @if ($emMl) colspan="2" @endif></td>
                            </tr>
                        </tfoot>
                    </table>
                    <p class="p-2 text-xs text-gray-500">Dir. e esq. são os lados do paciente.</p>
                </div>
            @endunless
        </div>

        {{-- O mapa do cadastro de mapas (sem ficha) não tem esta ação. --}}
        @if (method_exists($this, 'removerMapaAction'))
            <div>{{ $this->removerMapaAction }}</div>
        @endif
        @endif

        @unless ($soMarcas)
            {{-- Rastreio do produto --}}
            <div>
                <label class="mb-1 inline-flex min-h-11 cursor-pointer items-center gap-2 text-sm font-medium">
                    <input type="checkbox" :checked="mostraRastreio()" @change="ligarRastreio($event.target.checked)" class="rounded border-gray-300 text-primary-600" style="width: 22px; height: 22px">
                    Informar rastreio do produto (etiquetas)
                </label>
                <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4" x-show="mostraRastreio()">
                    @foreach (range(0, 3) as $i)
                        @php $n = $i + 1; @endphp
                        <div class="space-y-2 rounded-xl border border-dashed border-gray-300 p-3 dark:border-white/20">
                            <div class="text-xs font-semibold text-gray-500">Produto {{ $n }}</div>
                            <input type="text" maxlength="80" placeholder="Produto" class="{{ $campo }}" :value="etiquetas()[{{ $i }}].produto" @input="setEtiqueta({{ $i }}, 'produto', $event.target.value)" aria-label="Produto {{ $n }}" />
                            <div class="grid grid-cols-2 gap-2">
                                <input type="text" maxlength="40" placeholder="Lote" class="{{ $campo }}" :value="etiquetas()[{{ $i }}].lote" @input="setEtiqueta({{ $i }}, 'lote', $event.target.value)" aria-label="Lote {{ $n }}" />
                                <input type="text" inputmode="numeric" x-mask="99/9999" maxlength="7" placeholder="Val. mm/aaaa" class="{{ $campo }}" :value="etiquetas()[{{ $i }}].validade" @input="setEtiqueta({{ $i }}, 'validade', $event.target.value)" aria-label="Validade {{ $n }}" />
                            </div>
                            @if ($fotosLote ?? false)
                                {{-- Foto da etiqueta deste lote: vai junto ao salvar a aplicação. --}}
                                @if ($url = ($fotosSalvas[$n] ?? null))
                                    <a href="{{ $url }}" target="_blank"><img src="{{ $url }}" alt="Foto do lote {{ $n }}" class="rounded-lg border border-gray-200" style="height: 5rem; width: auto"></a>
                                @endif
                                <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full border border-gray-300 px-3 text-sm dark:border-white/20">
                                    <x-filament::icon icon="heroicon-o-camera" class="h-5 w-5" />
                                    <span>{{ isset($fotosSalvas[$n]) ? 'Trocar foto do lote' : 'Foto do lote' }}</span>
                                    <input type="file" accept="image/*" capture="environment" class="sr-only" wire:model="fotosLote.{{ $n }}">
                                </label>
                                <div wire:loading wire:target="fotosLote.{{ $n }}" class="text-xs text-gray-500">Enviando…</div>
                                <div class="text-xs text-success-600" x-show="$wire.fotosLote && $wire.fotosLote[{{ $n }}]">Foto pronta: será guardada ao salvar.</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endunless

        @if ($permiteFotos)
            {{-- Fotos do procedimento (antes / depois). --}}
            <div class="space-y-2">
                <div class="text-sm font-medium">Fotos do procedimento</div>
                <div class="flex flex-wrap gap-3">
                    @foreach ($fotosSalvasMapa as $i => ['url' => $url, 'rotulo' => $rotuloAtual])
                        <div class="space-y-1 rounded-xl border border-gray-200 p-2 dark:border-white/10">
                            <a href="{{ $url }}" target="_blank"><img src="{{ $url }}" alt="Foto {{ $i + 1 }}" class="rounded-lg" style="height: 7rem; width: auto"></a>
                            <div class="flex items-center gap-1">
                                <select class="min-h-11 rounded-lg border border-gray-300 bg-white px-2 text-sm dark:border-white/20 dark:bg-white/5" aria-label="Quando foi a foto {{ $i + 1 }}" wire:change="rotularFoto({{ $i }}, $event.target.value)">
                                    @foreach (\App\Domain\Aplicacao\Models\MapaAplicacao::ROTULOS_FOTO as $k => $rot)
                                        <option value="{{ $k }}" @selected($rotuloAtual === $k)>{{ $rot }}</option>
                                    @endforeach
                                </select>
                                <button type="button" class="min-h-11 px-2 text-sm text-danger-600" wire:click="removerFoto({{ $i }})" aria-label="Remover foto {{ $i + 1 }}">Remover</button>
                            </div>
                        </div>
                    @endforeach
                </div>
                <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full border border-gray-300 px-4 text-sm font-medium dark:border-white/20">
                    <x-filament::icon icon="heroicon-o-camera" class="h-5 w-5" />
                    <span>Tirar / enviar foto</span>
                    <input type="file" accept="image/*" capture="environment" multiple class="sr-only" wire:model="fotosNovas">
                </label>
                <span wire:loading wire:target="fotosNovas" class="text-sm text-gray-500">Enviando…</span>
            </div>
        @endif
    </div>
</x-dynamic-component>
