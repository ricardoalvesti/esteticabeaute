@extends('fichas.layout')
@section('titulo', 'Pronto')
@section('conteudo')
    <h1>Pronto, obrigado!</h1>
    <p>Devolva o aparelho à equipe.</p>
    @if ($travada)
        @if ($errors->any())<div class="erro" role="alert">{{ $errors->first() }}</div>@endif
        <form method="post" action="{{ route('fichas.destravar', $ficha->id) }}">
            @csrf
            <p><label for="senha">Sou da equipe: digite sua senha para voltar à ficha</label>
                <input type="password" id="senha" name="senha" required autocomplete="current-password"></p>
            <button type="submit">Voltar à ficha</button>
        </form>
    @else
        <p><a class="botao" href="{{ $voltar }}">Voltar à ficha</a></p>
    @endif
@endsection
