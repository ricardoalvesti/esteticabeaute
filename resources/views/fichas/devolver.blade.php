@extends('fichas.layout')
@section('titulo', 'Pronto')
@section('conteudo')
    <h1>Pronto, obrigado!</h1>
    <p>Devolva o aparelho à equipe.</p>
    <p><a class="botao principal" href="{{ $voltar }}">Sou da equipe: voltar à ficha</a></p>
@endsection
