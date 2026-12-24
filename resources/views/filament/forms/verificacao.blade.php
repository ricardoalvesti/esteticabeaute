{{-- Cloudflare Turnstile. A caixa é desenhada pela Cloudflare; a resposta vai para a propriedade "verificacao". --}}
<div
    class="es-verificacao"
    x-data="{
        caixa: null,
        montar() {
            const desenhar = () => {
                this.caixa = window.turnstile.render(this.$refs.caixa, {
                    sitekey: @js(config('services.turnstile.site_key')),
                    theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
                    size: 'flexible',
                    language: 'pt-br',
                    callback: (resposta) => this.$wire.set('verificacao', resposta, false),
                    'expired-callback': () => this.$wire.set('verificacao', null, false),
                })
            }
            if (window.turnstile) { return desenhar() }
            let script = document.querySelector('script[data-es-turnstile]')
            if (! script) {
                script = document.createElement('script')
                script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
                script.dataset.esTurnstile = ''
                document.head.appendChild(script)
            }
            script.addEventListener('load', desenhar, { once: true })
        },
        renovar() {
            if (this.caixa !== null) { window.turnstile.reset(this.caixa) }
        },
    }"
    x-init="montar()"
    x-on:es-verificacao-renovar.window="renovar()"
>
    {{-- O Livewire não pode redesenhar o que a Cloudflare colocou aqui dentro. --}}
    <div wire:ignore>
        <div x-ref="caixa" style="min-height:65px"></div>
    </div>

    @error('verificacao')
        <p role="alert" class="fi-fo-field-wrp-error-message" style="margin-top:.5rem">{{ $message }}</p>
    @enderror
</div>
