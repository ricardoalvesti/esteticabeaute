{{-- Mensagens prontas de WhatsApp no menu do atendimento da agenda. Recebe $atendimento. --}}
@php
    $mensagens = once(fn () => \App\Domain\Mensagens\Models\MensagemPronta::query()->where('ativo', true)->orderBy('nome')->get());
    $paciente = $atendimento->paciente;
@endphp
@if ($paciente && $paciente->telefoneWhatsapp() && $mensagens->isNotEmpty())
    <div style="border-top:1px solid rgb(0 0 0 / .08); margin:.25rem 0; padding-top:.25rem; font-size:.75rem; color:#666; padding-left:.5rem">WhatsApp</div>
    @foreach ($mensagens as $m)
        <a href="{{ $m->link($paciente, $atendimento) }}" target="_blank" rel="noopener" class="ag-btn" style="display:flex; border:0; justify-content:flex-start; width:100%">💬 {{ $m->nome }}</a>
    @endforeach
@endif
