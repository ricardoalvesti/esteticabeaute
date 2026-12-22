{{--
    Foto do paciente com troca em poucos toques: clique na foto -> Tirar foto (câmera), Enviar arquivo ou Remover.
    O arquivo é recortado em quadrado no próprio aparelho e reenviado (e o servidor recorta de novo, por segurança).
    Props: $paciente (já salvo), $tamanho (px do círculo).
--}}
@props(['paciente', 'tamanho' => 96])
@php($id = 'foto'.$paciente->id.'-'.\Illuminate\Support\Str::random(4))
<div
    x-data="{
        aberto: false, menu: false, etapa: 'escolher', url: @js($paciente->avatarUrl()), tem: @js($paciente->foto_path !== null),
        previa: null, blob: null, pronta: false, tocar: false, autorizada: @js($paciente->foto_autorizada_em !== null), erro: '', enviando: false, stream: null,
        rota: @js(route('pacientes.foto.salvar', $paciente->id)), rotaRemover: @js(route('pacientes.foto.remover', $paciente->id)), token: @js(csrf_token()),
        abrir(etapa) { this.menu = false; this.erro = ''; this.aberto = true; this.etapa = etapa; if (etapa === 'camera') this.iniciarCamera(); },
        fechar() { this.pararCamera(); this.aberto = false; this.previa = null; this.blob = null; },
        async iniciarCamera() {
            this.pronta = false; this.tocar = false;
            try {
                this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } }, audio: false });
                await this.$nextTick();
                const v = this.$refs.video; v.muted = true; v.playsInline = true; v.srcObject = this.stream;
                this.reproduzir();
            } catch (e) { this.etapa = 'escolher'; this.erro = 'Não consegui abrir a câmera. Permita o acesso ou use “Enviar arquivo”.'; }
        },
        // iPhone e iPad nem sempre começam o vídeo sozinhos: manda tocar e, se recusarem, oferece o botão.
        async reproduzir() {
            try { await this.$refs.video.play(); this.tocar = false; } catch (e) { this.tocar = true; }
        },
        pararCamera() { if (this.stream) { this.stream.getTracks().forEach(t => t.stop()); this.stream = null; } },
        recortar(fonte, w, h) {
            const lado = Math.min(w, h), c = document.createElement('canvas'); c.width = c.height = Math.min(lado, 800);
            c.getContext('2d').drawImage(fonte, (w - lado) / 2, (h - lado) / 2, lado, lado, 0, 0, c.width, c.height);
            c.toBlob(b => { this.blob = b; this.previa = URL.createObjectURL(b); this.etapa = 'confirmar'; }, 'image/jpeg', 0.9);
        },
        capturar() { const v = this.$refs.video; this.recortar(v, v.videoWidth, v.videoHeight); this.pararCamera(); },
        escolherArquivo(ev) {
            const f = ev.target.files[0]; ev.target.value = ''; if (!f) return;
            const img = new Image(); img.onload = () => { this.abrir('confirmar'); this.recortar(img, img.naturalWidth, img.naturalHeight); };
            img.onerror = () => { this.abrir('escolher'); this.erro = 'Não consegui ler essa imagem. Use JPG, PNG ou WEBP.'; };
            img.src = URL.createObjectURL(f);
        },
        async enviar() {
            if (!this.autorizada) { this.erro = 'Confirme que o paciente autorizou o uso da foto.'; return; }
            this.enviando = true; this.erro = '';
            const f = new FormData(); f.append('foto', this.blob, 'foto.jpg'); f.append('autorizada', '1');
            try {
                const r = await fetch(this.rota, { method: 'POST', headers: { 'X-CSRF-TOKEN': this.token, 'Accept': 'application/json' }, body: f });
                const d = await r.json().catch(() => ({}));
                if (!r.ok) { this.erro = d.message || 'Não foi possível salvar a foto.'; this.enviando = false; return; }
                this.url = d.url; this.tem = true; this.fechar();
            } catch (e) { this.erro = 'Sem conexão. Tente de novo.'; }
            this.enviando = false;
        },
        async remover() {
            this.menu = false;
            const r = await fetch(this.rotaRemover, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': this.token, 'Accept': 'application/json' } });
            if (r.ok) { const d = await r.json(); this.url = d.url; this.tem = false; }
        }
    }"
    x-on:keydown.escape.window="aberto ? fechar() : (menu = false)"
    {{ $attributes->class('relative inline-block') }}
>
    <button type="button" x-on:click="menu = !menu" class="group relative block rounded-full focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600"
            style="width: {{ $tamanho }}px; height: {{ $tamanho }}px" aria-label="Foto do paciente: trocar ou remover" :aria-expanded="menu">
        <img :src="url" alt="" class="h-full w-full rounded-full object-cover ring-2 ring-white shadow dark:ring-gray-800">
        <span class="absolute -bottom-1 -right-1 grid h-9 w-9 place-items-center rounded-full bg-primary-600 es-sobre-pri shadow ring-2 ring-white dark:ring-gray-900" aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M4 8h3l2-3h6l2 3h3v12H4z"/><circle cx="12" cy="14" r="4"/></svg>
        </span>
    </button>

    <div x-show="menu" x-cloak x-on:click.outside="menu = false" x-transition.opacity
         class="absolute left-0 top-full z-20 mt-2 w-56 overflow-hidden rounded-xl border border-gray-200 bg-white py-1 text-sm shadow-lg dark:border-white/10 dark:bg-gray-900">
        <button type="button" x-on:click="abrir('camera')" class="flex min-h-11 w-full items-center gap-3 px-4 text-left hover:bg-gray-50 dark:hover:bg-white/5">📷 Tirar foto</button>
        <label class="flex min-h-11 w-full cursor-pointer items-center gap-3 px-4 hover:bg-gray-50 dark:hover:bg-white/5">🖼️ Enviar arquivo
            <input type="file" accept="image/*" class="sr-only" x-on:change="menu = false; escolherArquivo($event)">
        </label>
        <button type="button" x-show="tem" x-on:click="remover()" class="flex min-h-11 w-full items-center gap-3 px-4 text-left text-danger-600 hover:bg-gray-50 dark:hover:bg-white/5">🗑️ Remover foto</button>
    </div>

    <template x-teleport="body">
        <div x-show="aberto" x-cloak class="fixed inset-0 z-[1000] grid place-items-center bg-black/60 p-4" role="dialog" aria-modal="true" aria-label="Foto do paciente">
            <div class="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl dark:bg-gray-900" x-on:click.outside="fechar()">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="text-base font-semibold" x-text="etapa === 'camera' ? 'Tirar foto' : (etapa === 'confirmar' ? 'Usar esta foto?' : 'Foto do paciente')"></h3>
                    <button type="button" x-on:click="fechar()" class="grid h-9 w-9 place-items-center rounded-full hover:bg-gray-100 dark:hover:bg-white/10" aria-label="Fechar">✕</button>
                </div>

                <div x-show="etapa === 'camera'">
                    <div class="relative aspect-[4/3] overflow-hidden rounded-xl bg-gray-900">
                        <video x-ref="video" autoplay playsinline muted x-on:playing="pronta = true; tocar = false" class="h-full w-full object-cover" style="transform: scaleX(-1)"></video>
                        <svg viewBox="0 0 120 90" class="pointer-events-none absolute inset-0 m-auto w-3/5" fill="none" stroke="#fff" stroke-opacity=".8" stroke-width="1.5" stroke-dasharray="5 4"><ellipse cx="60" cy="42" rx="26" ry="34"/></svg>
                        <button type="button" x-show="tocar" x-on:click="reproduzir()" class="absolute inset-0 grid place-items-center text-sm font-semibold text-white" style="background: rgba(0,0,0,.6)">Toque para ver a câmera</button>
                    </div>
                    <p class="mt-2 text-center text-xs text-gray-500">Centralize o rosto na moldura.</p>
                    <div class="mt-3 flex justify-center">
                        <button type="button" x-on:click="capturar()" :disabled="!pronta" :style="pronta ? '' : 'opacity:.4'" class="h-16 w-16 rounded-full border-4 border-white bg-accent-600 shadow ring-2 ring-accent-600 hover:opacity-90" aria-label="Capturar foto"></button>
                    </div>
                </div>

                <div x-show="etapa === 'confirmar'">
                    <div class="mx-auto aspect-square w-56 overflow-hidden rounded-full bg-gray-100"><img :src="previa" alt="Prévia da foto" class="h-full w-full object-cover"></div>
                    <label class="mt-4 flex items-start gap-3 text-sm">
                        <input type="checkbox" x-model="autorizada" class="mt-1 h-5 w-5 rounded border-gray-300 text-primary-600">
                        <span>O paciente <strong>autorizou</strong> o uso da foto no cadastro. A foto fica protegida e só a equipe da clínica (e o próprio paciente no portal) a vê.</span>
                    </label>
                    <div class="mt-4 flex justify-end gap-2">
                        <button type="button" x-on:click="abrir('camera')" class="min-h-11 rounded-lg border border-gray-300 px-4 text-sm font-medium hover:bg-gray-50 dark:border-white/20 dark:hover:bg-white/5">Tirar outra</button>
                        <button type="button" x-on:click="enviar()" :disabled="enviando" class="min-h-11 rounded-lg bg-primary-600 px-5 text-sm font-semibold es-sobre-pri hover:bg-primary-500 disabled:opacity-60"><span x-text="enviando ? 'Salvando…' : 'Usar esta foto'"></span></button>
                    </div>
                </div>

                <div x-show="etapa === 'escolher'" class="py-2 text-center text-sm text-gray-600 dark:text-gray-300">
                    <p>Escolha como adicionar a foto.</p>
                    <div class="mt-3 flex justify-center gap-2">
                        <button type="button" x-on:click="abrir('camera')" class="min-h-11 rounded-lg bg-primary-600 px-4 text-sm font-semibold es-sobre-pri">Tirar foto</button>
                        <label class="inline-flex min-h-11 cursor-pointer items-center rounded-lg border border-gray-300 px-4 text-sm font-medium dark:border-white/20">Enviar arquivo<input type="file" accept="image/*" class="sr-only" x-on:change="escolherArquivo($event)"></label>
                    </div>
                </div>

                <p x-show="erro" x-text="erro" class="mt-3 rounded-lg bg-danger-50 px-3 py-2 text-sm font-medium text-danger-700 dark:bg-danger-500/10 dark:text-danger-400" role="alert"></p>
            </div>
        </div>
    </template>
</div>
