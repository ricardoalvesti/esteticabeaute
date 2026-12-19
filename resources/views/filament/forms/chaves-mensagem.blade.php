{{-- Chaves do sistema para a mensagem: um toque coloca a chave no texto, onde o cursor estiver. --}}
@php($chaves = \App\Domain\Mensagens\Models\MensagemPronta::VARIAVEIS)
<style>
    .es-chave { display: inline-flex; flex-direction: column; align-items: flex-start; justify-content: center; min-height: 2.75rem; padding: .25rem .75rem; text-align: left; border-radius: .5rem; border: 1px solid rgb(156 163 175 / .5); }
    .es-chave:hover { background: rgb(156 163 175 / .15); }
    .es-chave-nome { font-size: .875rem; font-weight: 600; color: var(--primary-500); }
    .es-chave-desc { font-size: .75rem; opacity: .7; }
</style>
<div
    x-data="{
        chaves: @js($chaves),
        texto: '',
        campo() { return this.$root.closest('form')?.querySelector('textarea[id$=\'.texto\']'); },
        inserir(chave) {
            const c = this.campo();
            if (!c) return;
            const ini = c.selectionStart ?? c.value.length, fim = c.selectionEnd ?? c.value.length;
            c.value = c.value.slice(0, ini) + chave + c.value.slice(fim);
            c.dispatchEvent(new Event('input', { bubbles: true }));
            c.focus();
            c.setSelectionRange(ini + chave.length, ini + chave.length);
            this.atualizar();
        },
        atualizar() {
            let t = this.campo()?.value ?? '';
            for (const [k, v] of Object.entries(this.chaves)) t = t.split(k).join(v[1]);
            this.texto = t;
        },
    }"
    x-init="$nextTick(() => { atualizar(); campo()?.addEventListener('input', () => atualizar()); })"
    class="grid gap-3"
>
    <div>
        <p class="text-sm font-medium text-gray-950 dark:text-white">Toque para colocar no texto</p>
        <p class="text-xs text-gray-500 dark:text-gray-400">O sistema troca cada chave pelo dado real na hora de enviar. Ela entra onde o cursor estiver.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        @foreach ($chaves as $chave => [$descricao])
            <button type="button" x-on:click="inserir(@js($chave))" title="{{ $descricao }}"
                class="es-chave">
                <span class="es-chave-nome">{{ $chave }}</span>
                <span class="es-chave-desc">{{ $descricao }}</span>
            </button>
        @endforeach
    </div>
    <div x-show="texto" x-cloak class="rounded-lg bg-gray-50 p-3 text-sm dark:bg-white/5">
        <p class="mb-1 text-xs font-medium text-gray-500 dark:text-gray-400">Como vai aparecer (com dados de exemplo)</p>
        <p class="whitespace-pre-line" x-text="texto"></p>
    </div>
</div>
