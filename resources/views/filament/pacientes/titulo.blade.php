{{-- Título da ficha: foto (clique para trocar), nome, idade e alertas de cuidado. --}}
<div class="flex items-center gap-4">
    <x-foto-paciente :paciente="$paciente" :tamanho="84" />
    <div class="min-w-0">
        <div class="truncate text-2xl font-bold tracking-tight">{{ $paciente->nome }}</div>
        <div class="mt-0.5 text-sm font-normal text-gray-500 dark:text-gray-400">
            {{ $paciente->idadeTexto() ?? 'Idade não informada' }}
            @if($paciente->sexo) · {{ $paciente::SEXOS[$paciente->sexo] ?? '' }} @endif
            @if($paciente->telefone) · {{ $paciente->telefone }} @endif
            · Paciente desde {{ \App\Support\Fuso::local($paciente->created_at)?->format('m/Y') }}
        </div>
        <div class="mt-1.5 flex flex-wrap gap-1.5">
            @if(filled($paciente->alergias))
                <span class="inline-flex items-center rounded-full bg-danger-50 px-2.5 py-0.5 text-xs font-semibold text-danger-700 dark:bg-danger-500/10 dark:text-danger-400">Alergia: {{ \Illuminate\Support\Str::limit($paciente->alergias, 60) }}</span>
            @endif
            @if($paciente->aceite_lgpd_em === null)
                <span class="inline-flex items-center rounded-full bg-warning-50 px-2.5 py-0.5 text-xs font-semibold text-warning-700 dark:bg-warning-500/10 dark:text-warning-400">Falta autorização LGPD</span>
            @endif
            @unless($paciente->ativo)
                <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-600 dark:bg-white/10 dark:text-gray-300">Inativo</span>
            @endunless
        </div>
    </div>
</div>
