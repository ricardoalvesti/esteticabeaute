@php
    use App\Domain\Aplicacao\RostoAnatomico as R;

    $caminho = $getStatePath();
    $base = preg_replace('/pontos$/', '', $caminho);
    $conjunto = $conjunto ?? 'padrao';
    $unidade = $unidade ?? 'U';
    $emMl = $unidade === 'mL';
    $soMarcas = $unidade === 'frasco';
    $zonas = collect(array_keys(R::VISTAS))->mapWithKeys(fn ($v) => [$v => R::zonas($v, $conjunto)])->all();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            pontos: $wire.$entangle('{{ $caminho }}'),
            sexo: $wire.$entangle('{{ $base }}sexo'),
            rastreio: $wire.$entangle('{{ $base }}rastreio'),
            camada: 'musculos',
            sel: null,
            padrao: {{ $emMl ? 0.1 : ($soMarcas ? 0 : 2) }},
            unidade: @js($unidade),
            zonas: @js($zonas),
            regioes: @js(R::regioes($conjunto)),
            vistas: @js(R::VISTAS),
            init() { if (!this.sexo) this.sexo = 'f'; },
            lista() { return Array.isArray(this.pontos) ? this.pontos : []; },
            etiquetas() { const e = (this.rastreio && this.rastreio.etiquetas) || []; return [0, 1, 2, 3].map(i => e[i] || { produto: '', lote: '', validade: '' }); },
            instr(r) { return (this.rastreio && this.rastreio.instr && this.rastreio.instr[r]) || ''; },
            setEtiqueta(i, campo, valor) {
                const e = this.etiquetas(); e[i] = { ...e[i], [campo]: valor };
                this.rastreio = { ...(this.rastreio || {}), etiquetas: e };
            },
            setInstr(r, valor) {
                const m = { ...((this.rastreio && this.rastreio.instr) || {}) };
                if (m[r] === valor) delete m[r]; else m[r] = valor;
                this.rastreio = { ...(this.rastreio || {}), instr: m };
            },
            plano(r) { return (this.rastreio && this.rastreio.plano && this.rastreio.plano[r]) || ''; },
            setPlano(r, valor) { this.rastreio = { ...(this.rastreio || {}), plano: { ...((this.rastreio && this.rastreio.plano) || {}), [r]: valor } }; },
            regiaoPerto(v, x, y) {
                let melhor = 1, menor = Infinity;
                for (const [r, zx, zy] of this.zonas[v]) { const d = (zx - x) ** 2 + (zy - y) ** 2; if (d < menor) { menor = d; melhor = r; } }
                return melhor;
            },
            tocar(e, v) {
                if (this.lista().length >= 60) return;
                const svg = e.currentTarget;
                const pt = svg.createSVGPoint(); pt.x = e.clientX; pt.y = e.clientY;
                const q = pt.matrixTransform(svg.getScreenCTM().inverse());
                const x = Math.round(q.x * 10) / 10, y = Math.round(q.y * 10) / 10;
                const r = this.regiaoPerto(v, x, y);
                const p = { id: String(Date.now()) + Math.floor(Math.random() * 1000), v, x, y, r, u: Number(this.padrao) || 0, nome: this.regioes[r] };
                this.pontos = [...this.lista(), p];
                this.sel = p.id;
            },
            atual() { return this.lista().find(p => p.id === this.sel) || null; },
            mudar(campo, valor) {
                this.pontos = this.lista().map(p => p.id === this.sel ? { ...p, [campo]: campo === 'u' ? (parseFloat(String(valor).replace(',', '.')) || 0) : valor } : p);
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
            total() { return this.lista().reduce((s, p) => s + (Number(p.u) || 0), 0); },
            lado(p) { return p.v === 'd' ? 'D' : (p.v === 'e' ? 'E' : (p.x < 100 ? 'D' : 'E')); },
            linhas() {
                return Object.entries(this.regioes).map(([r, nome]) => {
                    const ps = this.lista().filter(p => Number(p.r) === Number(r));
                    const soma = l => ps.filter(p => this.lado(p) === l).reduce((s, p) => s + (Number(p.u) || 0), 0);
                    return { r, nome, d: soma('D'), e: soma('E'), tem: ps.length > 0 };
                });
            },
            fmt(n, c = 2) { return Number(n).toLocaleString('pt-BR', { maximumFractionDigits: c }); },
            conc() {
                const u = parseFloat(String($wire.data?.frasco_unidades ?? '').replace(',', '.'));
                const ml = parseFloat(String($wire.data?.diluente_ml ?? '').replace(',', '.'));
                return u > 0 && ml > 0 ? u / ml : 0;
            },
        }"
        class="space-y-4"
    >
        {{-- Desenho e camada --}}
        <div class="flex flex-wrap items-end gap-4">
            <div>
                <div class="mb-1 text-xs font-medium text-gray-500">Desenho</div>
                <div class="inline-flex overflow-hidden rounded-lg border border-gray-300 dark:border-white/20" role="group" aria-label="Desenho">
                    <button type="button" class="min-h-11 px-4 text-sm font-medium" :class="sexo !== 'm' ? 'bg-primary-600 text-white' : ''" @click="sexo = 'f'">Feminino</button>
                    <button type="button" class="min-h-11 px-4 text-sm font-medium" :class="sexo === 'm' ? 'bg-primary-600 text-white' : ''" @click="sexo = 'm'">Masculino</button>
                </div>
            </div>
            <div>
                <div class="mb-1 text-xs font-medium text-gray-500">Camada</div>
                <div class="inline-flex overflow-hidden rounded-lg border border-gray-300 dark:border-white/20" role="group" aria-label="Camada">
                    <button type="button" class="min-h-11 px-4 text-sm font-medium" :class="camada === 'pele' ? 'bg-primary-600 text-white' : ''" @click="camada = 'pele'">Pele</button>
                    <button type="button" class="min-h-11 px-4 text-sm font-medium" :class="camada === 'musculos' ? 'bg-primary-600 text-white' : ''" @click="camada = 'musculos'">Músculos</button>
                </div>
            </div>
            @unless ($soMarcas)
            <div class="flex items-center gap-2">
                <label class="text-sm font-medium" for="padrao-unidades">{{ $emMl ? 'mL ao tocar' : 'Unidades ao tocar' }}</label>
                <input id="padrao-unidades" type="number" step="{{ $emMl ? 0.1 : 0.5 }}" min="0" x-model="padrao" class="w-24 rounded-lg border border-gray-300 bg-white px-2 py-2 text-sm dark:border-white/20 dark:bg-white/5" />
            </div>
            @endunless
        </div>

        <p class="text-sm text-gray-500 dark:text-gray-400">Toque no rosto para marcar um ponto (a região é escolhida sozinha). Toque num ponto para ajustar.</p>

        {{-- Três vistas --}}
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            @foreach (R::VISTAS as $v => $rotulo)
                <figure class="rounded-2xl bg-gray-50 p-2 text-center dark:bg-white/5">
                    <div class="relative mx-auto w-full max-w-xs" style="container-type: inline-size">
                    <svg viewBox="0 0 {{ R::LARGURA }} {{ R::ALTURA }}" class="block w-full cursor-crosshair touch-manipulation select-none" role="img" aria-label="{{ $rotulo }}" @click="tocar($event, '{{ $v }}')">
                        @foreach (['f', 'm'] as $s)
                            @foreach ([false, true] as $mus)
                                <g x-show="(sexo === 'm' ? 'm' : 'f') === '{{ $s }}' && (camada === 'musculos') === {{ $mus ? 'true' : 'false' }}">{!! R::desenho($v, $s, $mus) !!}</g>
                            @endforeach
                        @endforeach
                        @foreach ($zonas[$v] as [$n, $zx, $zy])
                            <g pointer-events="none"><circle cx="{{ $zx }}" cy="{{ $zy }}" r="7" fill="#fff" fill-opacity=".5" stroke="#7a52a3" stroke-opacity=".55" stroke-dasharray="2 2"/><text x="{{ $zx }}" y="{{ $zy + 3 }}" font-size="8" text-anchor="middle" fill="#5a3f82" font-weight="700">{{ $n }}</text></g>
                        @endforeach
                    </svg>
                    <template x-for="p in lista().filter(p => p.v === '{{ $v }}')" :key="p.id">
                        <button type="button" @click.stop="sel = p.id" class="absolute flex items-center justify-center rounded-full font-bold text-white shadow"
                            :style="`left:${p.x / {{ R::LARGURA }} * 100}%;top:${p.y / {{ R::ALTURA }} * 100}%;width:11%;aspect-ratio:1;transform:translate(-50%,-50%);font-size:min(3.2cqw, 12px);background:${sel === p.id ? '#8a1f3c' : '#c13d5c'};border:2px solid ${sel === p.id ? '#f59e0b' : 'white'}`"
                            :aria-label="'Ponto de ' + p.u + ' ' + unidade" x-text="unidade === 'frasco' ? p.r : fmt(p.u, 2)"></button>
                    </template>
                    </div>
                    <figcaption class="mt-1 text-sm font-semibold">{{ $rotulo }}</figcaption>
                </figure>
            @endforeach
        </div>

        {{-- Em mL a tabela tem mais colunas: ocupa a largura toda. --}}
        <div @class(['grid grid-cols-1 gap-4', 'md:grid-cols-2' => ! $emMl]) data-mapa-colunas="{{ $emMl ? 1 : 2 }}">
            <div class="space-y-4">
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
                        <div class="text-sm font-medium">Ponto selecionado <span class="text-gray-500" x-text="'· ' + vistas[atual().v] + ' · região ' + atual().r"></span></div>
                        <div class="flex items-center gap-2">
                            <button type="button" class="h-11 w-11 rounded-lg border border-gray-300 text-lg dark:border-white/20" @click="passo(-{{ $emMl ? 0.1 : 0.5 }})" aria-label="Menos">−</button>
                            <input type="number" step="{{ $emMl ? 0.1 : 0.5 }}" min="0" max="500" class="w-24 rounded-lg border border-gray-300 bg-white px-2 py-2 text-center dark:border-white/20 dark:bg-white/5" :value="atual().u" @input="mudar('u', $event.target.value)" aria-label="Unidades do ponto" />
                            <button type="button" class="h-11 w-11 rounded-lg border border-gray-300 text-lg dark:border-white/20" @click="passo({{ $emMl ? 0.1 : 0.5 }})" aria-label="Mais">+</button>
                            <span class="text-sm text-gray-500">{{ $emMl ? 'mL' : 'unidades' }}</span>
                        </div>
                        <select class="w-full min-h-11 rounded-lg border border-gray-300 bg-white px-3 text-sm dark:border-white/20 dark:bg-white/5" :value="atual().r" @change="mudar('r', Number($event.target.value)); mudar('nome', regioes[$event.target.value])" aria-label="Região">
                            <template x-for="(nome, r) in regioes" :key="r"><option :value="r" :selected="Number(r) === Number(atual().r)" x-text="r + ' · ' + nome"></option></template>
                        </select>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="min-h-11 rounded-lg border border-gray-300 px-3 text-sm dark:border-white/20" @click="espelhar()">Espelhar do outro lado</button>
                            <button type="button" class="min-h-11 rounded-lg border border-danger-300 px-3 text-sm text-danger-600" @click="remover()">Remover ponto</button>
                        </div>
                    </div>
                </template>

                <button type="button" class="text-sm text-gray-500 underline" x-show="lista().length" @click="limpar()">Limpar mapa</button>
            </div>

            @unless ($soMarcas)
            {{-- Tabela por região --}}
            <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-white/10">
                <table class="w-full text-sm">
                    <thead><tr class="text-left text-xs uppercase text-gray-500"><th class="p-2">#</th><th class="p-2">Região</th><th class="p-2 whitespace-nowrap" title="Direita / esquerda do paciente">D / E ({{ $unidade }})</th>@if ($emMl)<th class="p-2">Plano de aplicação</th>@endif<th class="p-2" title="A = agulha · C = cânula">A / C</th></tr></thead>
                    <tbody>
                        <template x-for="l in linhas()" :key="l.r">
                            <tr class="border-t border-gray-100 dark:border-white/5" :class="l.tem ? '' : 'opacity-50'">
                                <td class="p-2" x-text="l.r"></td>
                                <td class="p-2" x-text="l.nome"></td>
                                <td class="p-2 whitespace-nowrap" x-text="l.tem ? fmt(l.d, 2) + ' / ' + fmt(l.e, 2) : ''"></td>
                                @if ($emMl)<td class="p-1"><input type="text" maxlength="60" class="min-h-11 w-40 rounded-lg border border-gray-300 bg-white px-2 text-sm dark:border-white/20 dark:bg-white/5" :aria-label="'Plano de aplicação: ' + l.nome" :value="plano(l.r)" @input="setPlano(l.r, $event.target.value)" /></td>@endif
                                <td class="p-1 whitespace-nowrap">
                                    <button type="button" class="h-9 w-9 rounded-md border text-xs font-semibold" :class="instr(l.r) === 'A' ? 'border-primary-600 bg-primary-600 text-white' : 'border-gray-300 dark:border-white/20'" @click="setInstr(l.r, 'A')" aria-label="Agulha">A</button>
                                    <button type="button" class="h-9 w-9 rounded-md border text-xs font-semibold" :class="instr(l.r) === 'C' ? 'border-primary-600 bg-primary-600 text-white' : 'border-gray-300 dark:border-white/20'" @click="setInstr(l.r, 'C')" aria-label="Cânula">C</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                <p class="p-2 text-xs text-gray-500">D = direita do paciente · E = esquerda · A = agulha · C = cânula</p>
            </div>
            @endunless
        </div>

        @unless ($soMarcas)
        {{-- Rastreio do produto --}}
        <div>
            <div class="mb-1 text-sm font-medium">Rastreio do produto (etiquetas)</div>
            <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                <template x-for="i in [0, 1, 2, 3]" :key="i">
                    <div class="space-y-2 rounded-xl border border-dashed border-gray-300 p-3 dark:border-white/20">
                        <div class="text-xs font-semibold text-gray-500" x-text="'Produto ' + (i + 1)"></div>
                        <input type="text" maxlength="80" placeholder="Produto" class="w-full min-h-11 rounded-lg border border-gray-300 bg-white px-3 text-sm dark:border-white/20 dark:bg-white/5" :value="etiquetas()[i].produto" @input="setEtiqueta(i, 'produto', $event.target.value)" aria-label="Produto" />
                        <div class="grid grid-cols-2 gap-2">
                            <input type="text" maxlength="40" placeholder="Lote" class="min-h-11 rounded-lg border border-gray-300 bg-white px-3 text-sm dark:border-white/20 dark:bg-white/5" :value="etiquetas()[i].lote" @input="setEtiqueta(i, 'lote', $event.target.value)" aria-label="Lote" />
                            <input type="text" maxlength="7" placeholder="Val. mm/aaaa" class="min-h-11 rounded-lg border border-gray-300 bg-white px-3 text-sm dark:border-white/20 dark:bg-white/5" :value="etiquetas()[i].validade" @input="setEtiqueta(i, 'validade', $event.target.value)" aria-label="Validade" />
                        </div>
                    </div>
                </template>
            </div>
        </div>
        @endunless
    </div>
</x-dynamic-component>
