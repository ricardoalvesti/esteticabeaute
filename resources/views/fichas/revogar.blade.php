@extends('fichas.layout')
@section('titulo', 'Revogar consentimento')
@section('conteudo')
    <h1>{{ str($ficha->paciente->nome)->before(' ') }}, quer retirar o consentimento?</h1>
    <p class="suave">{{ $ficha->nome() }}. Nada do que foi registrado é apagado.</p>

    @if ($errors->any())<div class="erro" role="alert">{{ $errors->first() }}</div>@endif

    <div class="texto">{{ $textos['revogacao'] }}</div>

    <form method="post" action="{{ route('fichas.revogar', $ficha->id) }}">
        @csrf
        <p><label for="motivo">Motivo (opcional)</label><input type="text" id="motivo" name="motivo" maxlength="500" value="{{ old('motivo') }}"></p>
        @include('fichas.quadro-assinatura', ['rotulo' => 'Assine para revogar'])
        <button type="submit" class="principal perigo">Revogar meu consentimento</button>
        <p style="text-align:center"><a class="botao" href="{{ $voltar }}">Não, voltar</a></p>
    </form>
@endsection
