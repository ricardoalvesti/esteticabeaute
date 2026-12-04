@extends('fichas.layout')
@section('titulo', 'Termo de consentimento')
@section('conteudo')
    <h1>{{ str($ficha->paciente->nome)->before(' ') }}, leia com calma antes de assinar</h1>
    <p class="suave">{{ implode(' · ', array_filter([$ficha->paciente->nome, $ficha->paciente->idadeTexto()])) }}</p>
    <p class="suave">Termo de consentimento: {{ $ficha->nome() }}. Pode perguntar o que quiser à equipe.</p>

    @if ($pendencias)
        <div class="erro" role="alert">{{ implode(' ', $pendencias) }}</div>
        <p><a class="botao principal" href="{{ $voltar }}">Voltar à anamnese</a></p>
    @else
        @if ($errors->any())<div class="erro" role="alert">{{ $errors->first() }}</div>@endif

        <div class="texto">{{ $textos['paciente'] }}</div>

        @if ($textos['produto'])
            <div class="texto">{{ $textos['produto'] }}

Produto: {{ $ficha->produto_informado['nome'] ?? '—' }} · Lote: {{ $ficha->produto_informado['lote'] }} · Validade: {{ $ficha->produto_informado['validade'] }}</div>
        @endif

        <form method="post" action="{{ route('fichas.assinar', $ficha->id) }}">
            @csrf
            <input type="hidden" name="selo" value="{{ $selo }}">
            <label class="aceite"><input type="checkbox" name="termo" value="1" required @checked(old('termo'))><span><strong>Li, entendi e autorizo o procedimento.</strong> Não escondi informações sobre minha saúde.</span></label>
            <label class="aceite"><input type="checkbox" name="cuidados" value="1" required @checked(old('cuidados'))><span>Estou ciente das orientações e cuidados antes e depois.</span></label>
            @if ($textos['imagem'])
                <label class="aceite opcional"><input type="checkbox" name="imagem" value="1" @checked(old('imagem'))><span><strong>Opcional:</strong> {{ $textos['imagem'] }} Dizer não não muda o seu atendimento.</span></label>
            @endif

            @include('fichas.quadro-assinatura', ['rotulo' => 'Assine com o dedo'])

            <button type="submit" class="principal">Assinar e devolver à profissional</button>
            <p class="suave" style="text-align:center;font-size:.85rem">Registramos data, hora e a cópia exata deste texto. Você pode desistir antes do procedimento.</p>
        </form>
    @endif
@endsection
