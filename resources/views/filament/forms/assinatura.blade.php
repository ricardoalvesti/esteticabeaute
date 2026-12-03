{{-- Quadro de assinatura dentro de formulários do painel: o estado é o PNG em data URL. --}}
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            valor: $wire.$entangle('{{ $getStatePath() }}'),
            desenhando: false,
            ctx: null,
            init() {
                this.ctx = this.$refs.quadro.getContext('2d');
                Object.assign(this.ctx, { lineWidth: 3.5, lineCap: 'round', lineJoin: 'round', strokeStyle: '#1f2a28' });
            },
            ponto(e) { const c = this.$refs.quadro, r = c.getBoundingClientRect(); return [(e.clientX - r.left) * c.width / r.width, (e.clientY - r.top) * c.height / r.height]; },
            comecar(e) { this.desenhando = true; this.$refs.quadro.setPointerCapture(e.pointerId); this.ctx.beginPath(); this.ctx.moveTo(...this.ponto(e)); },
            riscar(e) { if (!this.desenhando) return; this.ctx.lineTo(...this.ponto(e)); this.ctx.stroke(); },
            parar() { if (!this.desenhando) return; this.desenhando = false; this.valor = this.$refs.quadro.toDataURL('image/png'); },
            limpar() { this.ctx.clearRect(0, 0, this.$refs.quadro.width, this.$refs.quadro.height); this.valor = null; },
        }"
        wire:ignore
        class="space-y-2"
    >
        <canvas x-ref="quadro" width="720" height="240" aria-label="Quadro de assinatura"
            class="block w-full rounded-xl border-2 border-dashed border-primary-600 bg-white" style="height: 170px; touch-action: none; cursor: crosshair; border: 2px dashed #2a7c71"
            @pointerdown.prevent="comecar($event)" @pointermove="riscar($event)" @pointerup="parar()" @pointercancel="parar()"></canvas>
        <x-filament::button type="button" color="gray" x-on:click="limpar()">Limpar</x-filament::button>
    </div>
</x-dynamic-component>
