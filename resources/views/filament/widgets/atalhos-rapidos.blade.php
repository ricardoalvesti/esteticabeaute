<x-filament-widgets::widget>
    <div class="es-atalhos">
        @foreach ($this->getAtalhos() as $a)
            <a href="{{ $a['url'] }}" wire:navigate @class(['es-atalho', 'es-atalho-rose' => $a['rose'] ?? false])>
                <span class="es-atalho-icone"><x-filament::icon :icon="$a['icone']" class="h-6 w-6" /></span>
                <strong>{{ $a['titulo'] }}</strong>
                <span class="es-atalho-desc">{{ $a['desc'] }}</span>
            </a>
        @endforeach
    </div>
</x-filament-widgets::widget>
