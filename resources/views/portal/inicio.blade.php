@extends('portal.layout')

@section('titulo', 'Meu espaço')
@section('clinica', $clinica->nome)

@section('conteudo')
    <div style="display:flex;align-items:center;gap:14px">
        @if($paciente->foto_path)
            <img src="{{ route('portal.foto', ['v' => $paciente->foto_atualizada_em?->timestamp]) }}" alt="" width="64" height="64" style="border-radius:50%;object-fit:cover;flex:none">
        @endif
        <div>
            <h1>Olá, {{ str($paciente->nome)->before(' ') }}!</h1>
            <p class="sub">Aqui você confirma seus horários e envia seus exames.</p>
        </div>
    </div>

    <h2>Próximos atendimentos</h2>
    @forelse($proximos as $a)
        <div class="card">
            <div class="quando">{{ $a->data_hora->translatedFormat('l, d/m') }} às {{ $a->data_hora->format('H:i') }}</div>
            <div class="meta">{{ $a->procedimento?->nome ?? 'Atendimento' }}@if($a->etapa) · {{ $a->etapa }}@endif</div>

            @if($a->confirmado_em)
                <p><span class="selo ok">Presença confirmada</span></p>
            @elseif($a->remarcacao_pedida_em)
                <p><span class="selo aviso">Pedido de novo horário enviado</span></p>
            @endif

            <div class="acoes">
                @unless($a->confirmado_em)
                    <form method="post" action="{{ route('portal.confirmar', $a->id) }}">@csrf
                        <button class="btn-principal" type="submit">Confirmar presença</button>
                    </form>
                @endunless
                @unless($a->remarcacao_pedida_em)
                    <details>
                        <summary>Preciso de outro horário</summary>
                        <form method="post" action="{{ route('portal.remarcar', $a->id) }}">@csrf
                            <label for="motivo{{ $a->id }}">Quer contar o motivo? (opcional)</label>
                            <input id="motivo{{ $a->id }}" type="text" name="motivo" maxlength="300" placeholder="Ex.: tenho um compromisso">
                            <div class="acoes"><button class="btn-rose" type="submit">Pedir novo horário</button></div>
                        </form>
                    </details>
                @endunless
            </div>
        </div>
    @empty
        <div class="card"><span class="meta">Você não tem atendimentos marcados. Fale com a clínica para agendar.</span></div>
    @endforelse

    <h2>Exames pedidos pela clínica</h2>
    @forelse($solicitacoes as $s)
        <div class="card">
            <div class="meta">Pedido de {{ $s->solicitada_em->format('d/m/Y') }}</div>
            <ul class="lista">
                @foreach($s->exames as $e)
                    @php($recebido = $s->resultados->where('exame_id', $e->id)->isNotEmpty())
                    <li>
                        <strong>{{ $e->nome }}</strong>
                        @if($recebido) <span class="selo ok">Recebido</span> @endif
                        @if($e->preparo)<div class="preparo">Preparo: {{ $e->preparo }}</div>@endif
                        @unless($recebido)
                            <details>
                                <summary>Enviar o resultado</summary>
                                @include('portal.form-exame', ['exameId' => $e->id])
                            </details>
                        @endunless
                    </li>
                @endforeach
            </ul>
        </div>
    @empty
        <div class="card"><span class="meta">Nenhum exame pedido no momento.</span></div>
    @endforelse

    <h2>Enviar outro exame</h2>
    <div class="card">
        <p class="meta" style="margin-top:0">Já tem um exame que a clínica não pediu? Envie aqui para ficar no seu cadastro.</p>
        @include('portal.form-exame', ['exameId' => null])
    </div>

    @if($enviados->isNotEmpty())
        <h2>Enviados por você</h2>
        <div class="card">
            <ul class="lista">
                @foreach($enviados as $r)
                    <li>{{ $r->exame?->nome ?? $r->nome_original ?? 'Exame' }} <span class="meta">· {{ \App\Support\Fuso::local($r->created_at)->format('d/m/Y') }}</span></li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="post" action="{{ route('portal.sair') }}" style="margin-top:24px">@csrf
        <button class="btn-suave btn-largo" type="submit">Sair</button>
    </form>
@endsection

@section('rodape')
    {{ $clinica->nome }}@if($clinica->email) · {{ $clinica->email }}@endif<br>
    Seus dados ficam protegidos e só a clínica tem acesso a eles.
@endsection
