@php($ficha = $this->ficha())
<x-filament-panels::page>
    @if ($ficha->trashed())
        <div role="status" class="rounded-xl bg-gray-100 p-4 text-sm font-medium dark:bg-white/10">Ficha excluída em {{ \App\Support\Fuso::local($ficha->deleted_at)->format('d/m/Y H:i') }}. Disponível só para consulta.</div>
    @endif

    @include('filament.fichas.alertas', ['ficha' => $ficha])

    <x-filament::section heading="Anamnese">
        <dl class="divide-y divide-gray-100 text-sm dark:divide-white/10">
            @foreach ($ficha->copia_modelo['perguntas'] as $p)
                @php($r = $ficha->respostas[$p['id']] ?? null)
                <div class="flex flex-wrap justify-between gap-2 py-2">
                    <dt class="font-medium">{{ $p['texto'] }}</dt>
                    <dd>
                        @if (! $r)
                            <span class="text-gray-400">Sem resposta</span>
                        @elseif ($p['tipo'] === 'sim_nao')
                            {{ ['sim' => 'Sim', 'nao' => 'Não', 'nao_sei' => 'Não sei'][$r['v']] ?? '—' }}{{ filled($r['detalhe'] ?? null) ? ' · '.$r['detalhe'] : '' }}
                        @else
                            {{ $r['v'] }}
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </x-filament::section>

    @if (($mapas = $ficha->mapas()->orderBy('sessao')->orderBy('id')->get())->isNotEmpty())
        <x-filament::section heading="Aplicação">
            <ul class="divide-y divide-gray-100 text-sm dark:divide-white/10">
                @foreach ($mapas as $m)
                    <li class="flex flex-wrap justify-between gap-2 py-2">
                        <span class="font-medium">{{ $m->sessao ? $m->sessao.'ª sessão · ' : '' }}{{ $m->aplicada_em->format('d/m/Y') }}{{ $m->produto ? ' · '.$m->produto : '' }}</span>
                        <span>{{ $m->totalFormatado() }} · <a class="underline" target="_blank" href="{{ route('mapas-aplicacao.pdf', $m->id) }}">Mapa em PDF</a></span>
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif

    @if ($ficha->aceites)
        <x-filament::section heading="Consentimento">
            <div class="space-y-1 text-sm">
                <p>Assinado em {{ \App\Support\Fuso::local($ficha->assinada_em)?->format('d/m/Y H:i') }}.</p>
                <p>Uso de imagem (opcional): <strong>{{ ($ficha->aceites['imagem'] ?? false) ? 'autorizado' : 'não autorizado' }}</strong>.</p>
                @if ($ficha->revogada_em)
                    <p class="text-danger-600">Revogado em {{ \App\Support\Fuso::local($ficha->revogada_em)->format('d/m/Y H:i') }}{{ $ficha->revogacao_motivo ? ': '.$ficha->revogacao_motivo : '' }}.</p>
                @endif
                @if ($ficha->finalizada_em)
                    <p>Finalizada em {{ \App\Support\Fuso::local($ficha->finalizada_em)->format('d/m/Y H:i') }} · {{ $ficha->documentoProfissional() }}.</p>
                @endif
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
