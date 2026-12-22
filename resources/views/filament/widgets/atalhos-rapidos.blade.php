<x-filament-widgets::widget>
    <div class="es-atalhos">
        @foreach ($this->getAtalhos() as $a)
            <a href="{{ $a['url'] }}" wire:navigate title="{{ $a['desc'] }}" @class(['es-atalho', 'es-atalho-destaque' => $a['rose'] ?? false])>
                <span class="es-atalho-icone"><x-filament::icon :icon="$a['icone']" class="h-6 w-6" /></span>
                <span>{{ $a['titulo'] }}</span>
            </a>
        @endforeach
    </div>
</x-filament-widgets::widget>
