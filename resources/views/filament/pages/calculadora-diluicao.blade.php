<x-filament-panels::page>
    @php
        $d = $this->diluicao;
        $dose = $this->doseNumero;
        $destacado = $this->tipoDestacado;
        $dysport = $this->produto === 'dysport';
        $un = $dysport ? 'U Speywood' : 'U';
        $f = fn ($n, $c = 2) => \App\Domain\Aplicacao\Diluicao::formatar($n, $c);
    @endphp

    <x-filament::section icon="heroicon-o-beaker" description="Escolha o tipo e as unidades do frasco: o diluente vem calculado e pode ser ajustado. Os valores são sempre decisão do profissional.">
        <x-slot name="heading">Dados do frasco</x-slot>

        <div class="mb-6 space-y-2">
            <div class="text-sm font-medium" id="produto-diluicao">Produto</div>
            <div class="flex flex-wrap gap-2" role="group" aria-labelledby="produto-diluicao">
                @foreach (['padrao' => 'Botox / Botulift / Xeomin', 'dysport' => 'Dysport'] as $valor => $rotulo)
                    <x-filament::button class="min-h-11" :color="$this->produto === $valor ? 'primary' : 'gray'" aria-pressed="{{ $this->produto === $valor ? 'true' : 'false' }}" wire:click="escolherProduto('{{ $valor }}')">{{ $rotulo }}</x-filament::button>
                @endforeach
            </div>
            @if ($dysport)
                <p class="text-sm font-medium text-warning-600 dark:text-warning-400">Unidades Speywood não são intercambiáveis com outras marcas. Confira a bula.</p>
            @endif
        </div>

        @if ($dysport)
            <div class="mb-6 space-y-2">
                <div class="text-sm font-medium" id="fator-dysport">Fator do Dysport</div>
                <div class="flex flex-wrap gap-2" role="group" aria-labelledby="fator-dysport">
                    @foreach (['2.5' => '2,5', '3' => '3'] as $valor => $rotulo)
                        <x-filament::button class="min-h-11 min-w-11" :color="$this->fator === (string) $valor ? 'primary' : 'gray'" aria-pressed="{{ $this->fator === (string) $valor ? 'true' : 'false' }}" wire:click="escolherFator('{{ $valor }}')">{{ $rotulo }}</x-filament::button>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="mb-6 space-y-2">
            <div class="text-sm font-medium" id="tipo-diluicao">Tipo de diluição</div>
            <div class="flex flex-wrap gap-2" role="group" aria-labelledby="tipo-diluicao">
                @foreach (\App\Domain\Aplicacao\TipoDiluicao::cases() as $t)
                    <x-filament::button class="min-h-11" :color="$destacado === $t ? 'primary' : 'gray'" aria-pressed="{{ $destacado === $t ? 'true' : 'false' }}" wire:click="escolherTipo('{{ $t->value }}')">{{ $t->rotulo() }}</x-filament::button>
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 md:grid-cols-3">
            <div class="space-y-2">
                <label class="text-sm font-medium" for="frasco">{{ $dysport ? 'Frasco (Speywood)' : 'Unidades no frasco' }}</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="frasco" type="text" inputmode="decimal" wire:model.live="frasco" placeholder="{{ $dysport ? 'Ex.: 500' : 'Ex.: 150' }}" />
                </x-filament::input.wrapper>
                <div class="flex flex-wrap gap-2">
                    @foreach ($dysport ? [300, 500] : [50, 100, 150, 200, 300, 500] as $v)
                        <x-filament::button size="sm" color="gray" class="min-h-11 min-w-11" wire:click="escolher('frasco', '{{ $v }}')">{{ $v }} U</x-filament::button>
                    @endforeach
                </div>
            </div>

            <div class="space-y-2">
                <label class="text-sm font-medium" for="diluente">Diluente (mL)</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="diluente" type="text" inputmode="decimal" wire:model.live="diluente" placeholder="{{ $dysport ? 'Ex.: 2' : 'Ex.: 1,5' }}" />
                </x-filament::input.wrapper>
                <div class="flex flex-wrap gap-2">
                    @foreach (['0,5', '1', '2', '3', '4'] as $v)
                        <x-filament::button size="sm" color="gray" class="min-h-11 min-w-11" wire:click="escolher('diluente', '{{ $v }}')">{{ $v }} mL</x-filament::button>
                    @endforeach
                </div>
            </div>

            <div class="space-y-2">
                <label class="text-sm font-medium" for="dose">{{ $dysport ? 'Dose (Speywood)' : 'Dose desejada (unidades)' }}</label>
                <x-filament::input.wrapper>
                    <x-filament::input id="dose" type="text" inputmode="decimal" wire:model.live="dose" placeholder="Ex.: 4" />
                </x-filament::input.wrapper>
            </div>
        </div>

        @if ($d && ! $destacado)
            <p class="mt-4 text-sm font-medium text-warning-600 dark:text-warning-400" role="status">
                Diluente fora do padrão. Para este frasco: seca {{ $f($this->diluentePadraoMl(\App\Domain\Aplicacao\TipoDiluicao::Seca)) }} mL, molhada {{ $f($this->diluentePadraoMl(\App\Domain\Aplicacao\TipoDiluicao::Molhada)) }} mL.
            </p>
        @endif
    </x-filament::section>

    <x-filament::section icon="heroicon-o-calculator">
        <x-slot name="heading">Resultado</x-slot>

        @if (! $d)
            <p class="text-sm text-gray-500 dark:text-gray-400">Informe as unidades do frasco e o volume de diluente para ver a concentração.</p>
        @else
            <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                    <div class="text-sm text-gray-500 dark:text-gray-400">Concentração</div>
                    <div class="text-2xl font-semibold">{{ $f($d->concentracao()) }} {{ $un }}/mL</div>
                    <div class="text-sm text-gray-500 dark:text-gray-400">{{ $f($d->unidadesPorDecimoMl()) }} {{ $un }} em 0,1 mL</div>
                </div>

                @if ($dose > 0)
                    <div class="rounded-xl bg-primary-50 p-4 dark:bg-primary-500/10">
                        <div class="text-sm text-gray-500 dark:text-gray-400">Para {{ $f($dose) }} {{ $un }}, aspirar</div>
                        <div class="text-2xl font-semibold">{{ $f($d->volumeMl($dose), 3) }} mL</div>
                        <div class="text-sm text-gray-500 dark:text-gray-400">= {{ $f($d->marcasSeringa($dose), 1) }} marcas na seringa de 1 mL (100 marcas)</div>
                    </div>
                    <div class="rounded-xl bg-gray-50 p-4 dark:bg-white/5">
                        <div class="text-sm text-gray-500 dark:text-gray-400">Rendimento do frasco</div>
                        <div class="text-2xl font-semibold">{{ $f($d->dosesPorFrasco($dose), 1) }} doses</div>
                        <div class="text-sm text-gray-500 dark:text-gray-400">de {{ $f($dose) }} {{ $un }} cada</div>
                    </div>
                @else
                    <div class="rounded-xl bg-gray-50 p-4 text-sm text-gray-500 md:col-span-2 dark:bg-white/5 dark:text-gray-400">Informe a dose para ver o volume a aspirar.</div>
                @endif
            </div>
        @endif

        <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">
            Apoio de cálculo. Confira sempre a bula do produto, o diluente e a seringa usados. O Harmonisys não sugere doses nem diluições.
        </p>

        <div class="mt-3">
            <x-filament::button color="gray" size="sm" class="min-h-11" wire:click="limpar">Limpar</x-filament::button>
        </div>
    </x-filament::section>
</x-filament-panels::page>
