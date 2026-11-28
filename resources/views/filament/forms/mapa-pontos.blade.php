@php
    $caminho = $getStatePath();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            pontos: $wire.$entangle('{{ $caminho }}'),
            sel: null,
            padrao: 2,
            lista() { return Array.isArray(this.pontos) ? this.pontos : []; },
            tocar(e) {
                const r = this.$refs.svg.getBoundingClientRect();
                const p = {
                    id: String(Date.now()) + Math.floor(Math.random() * 1000),
                    x: Math.round((e.clientX - r.left) / r.width * 1000) / 10,
                    y: Math.round((e.clientY - r.top) / r.height * 1200) / 10,
                    u: Number(this.padrao) || 0,
                    nome: '',
                };
                if (this.lista().length >= 60) return;
                this.pontos = [...this.lista(), p];
                this.sel = p.id;
            },
            atual() { return this.lista().find(p => p.id === this.sel) || null; },
            mudar(campo, valor) {
                this.pontos = this.lista().map(p => p.id === this.sel ? { ...p, [campo]: campo === 'u' ? (parseFloat(String(valor).replace(',', '.')) || 0) : valor } : p);
            },
            passo(d) {
                const a = this.atual(); if (!a) return;
                this.mudar('u', Math.max(0, Math.round((Number(a.u) + d) * 100) / 100));
            },
            remover() { this.pontos = this.lista().filter(p => p.id !== this.sel); this.sel = null; },
            espelhar() {
                const a = this.atual(); if (!a) return;
                const n = { ...a, id: String(Date.now()) + Math.floor(Math.random() * 1000), x: Math.round((100 - a.x) * 10) / 10 };
                if (this.lista().length >= 60) return;
                this.pontos = [...this.lista(), n]; this.sel = n.id;
            },
            limpar() { if (confirm('Apagar todos os pontos do mapa?')) { this.pontos = []; this.sel = null; } },
            total() { return this.lista().reduce((s, p) => s + (Number(p.u) || 0), 0); },
            fmt(n, c = 2) { return Number(n).toLocaleString('pt-BR', { maximumFractionDigits: c }); },
            conc() {
                const u = parseFloat(String($wire.data?.frasco_unidades ?? '').replace(',', '.'));
                const ml = parseFloat(String($wire.data?.diluente_ml ?? '').replace(',', '.'));
                return u > 0 && ml > 0 ? u / ml : 0;
            },
        }"
        class="grid grid-cols-1 gap-4 md:grid-cols-2"
    >
        <div class="space-y-2">
            <p class="text-sm text-gray-500 dark:text-gray-400">Toque no rosto para marcar um ponto. Toque num ponto para ajustar.</p>
            <div x-ref="svg" class="relative mx-auto w-full max-w-sm select-none overflow-hidden rounded-2xl bg-gray-50 text-gray-700 dark:bg-white/5 dark:text-gray-200 touch-manipulation cursor-crosshair" style="aspect-ratio: 100 / 120; container-type: inline-size;" @click="tocar($event)">
                <svg viewBox="0 0 100 120" class="absolute inset-0 h-full w-full" role="img" aria-label="Mapa do rosto">
                    @include('partials.rosto-base')
                </svg>
                <template x-for="p in lista()" :key="p.id">
                    <button type="button" @click.stop="sel = p.id"
                        class="absolute flex items-center justify-center rounded-full font-bold text-white shadow"
                        :style="`left:${p.x}%;top:${p.y / 1.2}%;width:9%;aspect-ratio:1;transform:translate(-50%,-50%);font-size:3.6cqw;background:${sel === p.id ? '#0f766e' : '#14b8a6'};border:2px solid ${sel === p.id ? '#f59e0b' : 'white'}`"
                        :aria-label="'Ponto de ' + p.u + ' unidades'" x-text="fmt(p.u, 1)"></button>
                </template>
            </div>
        </div>

        <div class="space-y-4">
            <div class="flex items-center gap-2">
                <label class="text-sm font-medium" for="padrao-unidades">Unidades ao tocar</label>
                <input id="padrao-unidades" type="number" step="0.5" min="0" x-model="padrao" class="w-24 rounded-lg border border-gray-300 bg-white px-2 py-2 text-sm dark:border-white/20 dark:bg-white/5" />
            </div>

            <div class="rounded-xl bg-primary-50 p-4 dark:bg-primary-500/10">
                <div class="text-sm text-gray-500 dark:text-gray-400">Total</div>
                <div class="text-2xl font-semibold"><span x-text="fmt(total())"></span> U <span class="text-sm font-normal text-gray-500">em <span x-text="lista().length"></span> <span x-text="lista().length === 1 ? 'ponto' : 'pontos'"></span></span></div>
                <template x-if="conc() > 0">
                    <div class="text-sm text-gray-500 dark:text-gray-400">
                        Concentração <span x-text="fmt(conc())"></span> U/mL · volume total
                        <span x-text="fmt(total() / conc(), 3)"></span> mL
                        (<span x-text="fmt(total() / conc() * 100, 1)"></span> marcas na seringa de 100)
                    </div>
                </template>
            </div>

            <template x-if="atual()">
                <div class="space-y-3 rounded-xl border border-gray-200 p-4 dark:border-white/10">
                    <div class="text-sm font-medium">Ponto selecionado</div>
                    <div class="flex items-center gap-2">
                        <button type="button" class="h-11 w-11 rounded-lg border border-gray-300 text-lg dark:border-white/20" @click="passo(-0.5)" aria-label="Menos 0,5 unidade">−</button>
                        <input type="number" step="0.5" min="0" max="500" class="w-24 rounded-lg border border-gray-300 bg-white px-2 py-2 text-center dark:border-white/20 dark:bg-white/5" :value="atual().u" @input="mudar('u', $event.target.value)" aria-label="Unidades do ponto" />
                        <button type="button" class="h-11 w-11 rounded-lg border border-gray-300 text-lg dark:border-white/20" @click="passo(0.5)" aria-label="Mais 0,5 unidade">+</button>
                        <span class="text-sm text-gray-500">unidades</span>
                    </div>
                    <input type="text" maxlength="40" placeholder="Região (opcional). Ex.: glabela" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/20 dark:bg-white/5" :value="atual().nome" @input="mudar('nome', $event.target.value)" aria-label="Nome da região" />
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-white/20" @click="espelhar()">Espelhar do outro lado</button>
                        <button type="button" class="rounded-lg border border-danger-300 px-3 py-2 text-sm text-danger-600" @click="remover()">Remover ponto</button>
                    </div>
                </div>
            </template>

            <button type="button" class="text-sm text-gray-500 underline" x-show="lista().length" @click="limpar()">Limpar mapa</button>
        </div>
    </div>
</x-dynamic-component>
