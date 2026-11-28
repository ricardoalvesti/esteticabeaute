@extends('portal.layout')

@section('titulo', 'Link indisponível')

@section('conteudo')
    @if(session('saiu'))
        <h1>Até logo!</h1>
        <p class="sub">Você saiu do seu espaço. Para voltar, use o link que a clínica enviou.</p>
    @else
        <h1>Este link não está mais disponível</h1>
        <p class="sub">Ele pode ter vencido ou sido substituído por um novo. Peça à clínica um novo link de acesso, por mensagem ou pessoalmente.</p>
    @endif
@endsection
