<x-filament-panels::page>
    <form wire:submit="salvar" class="es-logo">
        <section class="es-cartao">
            <h2>Qual logo usar</h2>

            <label class="es-logo-op">
                <input type="radio" wire:model.live="usar" value="clinica">
                <span><strong>Logo da clínica</strong><small>PNG ou JPG, até 2 MB. Fundo branco ou transparente fica melhor.</small></span>
                <span class="es-logo-fig">@if ($propria)<img src="{{ $propria }}" alt="Logo atual da clínica">@else<small>Sem imagem</small>@endif</span>
            </label>
            <div class="es-logo-botoes">
                <label class="es-botao">
                    <input type="file" class="fi-sr-only" wire:model="arquivo" accept="image/png,image/jpeg">
                    <span wire:loading.remove wire:target="arquivo">{{ $propria ? 'Trocar imagem' : 'Escolher imagem' }}</span>
                    <span wire:loading wire:target="arquivo">Enviando…</span>
                </label>
                @if ($propria)
                    <button type="button" class="es-botao" wire:click="remover" wire:confirm="Remover a logo da clínica?">Remover</button>
                @endif
            </div>
            @error('arquivo')<p class="es-negativo" role="alert">Não foi possível enviar. Use PNG ou JPG de até 2 MB.</p>@enderror

            <label class="es-logo-op">
                <input type="radio" wire:model.live="usar" value="sistema">
                <span><strong>Logo padrão do sistema</strong><small>A flor do Harmonisys.</small></span>
                <span class="es-logo-fig"><img src="{{ $padrao }}" alt=""></span>
            </label>
        </section>

        <section class="es-cartao">
            <h2>Como vai aparecer</h2>
            <div class="es-logo-previa">
                <img src="{{ $emUso }}" alt="">
                <strong>{{ $conta->nome }}</strong>
                <span>Atendimentos realizados</span>
            </div>
            <button type="submit" class="es-botao es-botao-pri" wire:loading.attr="disabled" wire:target="arquivo, salvar">Salvar</button>
        </section>
    </form>
</x-filament-panels::page>
