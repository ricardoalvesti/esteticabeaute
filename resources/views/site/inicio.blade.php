{{-- Página inicial pública. Desenho escolhido em docs/mockups/mockups-v0.34-landing-rodada3-h-capa.html. --}}
@php($entrar = route('filament.clinica.auth.login'))
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titulo }}</title>
    <meta name="description" content="{{ $descricao }}">
    <link rel="canonical" href="{{ $endereco }}">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <meta name="theme-color" content="#fcf1ec">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:site_name" content="Harmonisys">
    <meta property="og:title" content="{{ $titulo }}">
    <meta property="og:description" content="{{ $descricao }}">
    <meta property="og:url" content="{{ $endereco }}">
    <meta property="og:image" content="{{ $imagem }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Harmonisys, sistema para clínicas de estética e saúde">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="icon" href="{{ asset('img/favicon.svg') }}?v=3" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('img/icone-180.png') }}?v=3">
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap">
    @include('site.estilo')
    <script type="application/ld+json">{!! json_encode($dadosEstruturados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
</head>
<body>
<header class="topo">
<div class="wrap"><a class="marca" href="{{ route('site.inicio') }}" aria-label="Harmonisys, página inicial"><img src="{{ asset('img/logo.svg') }}?v=3" alt="" width="42" height="42">@include('partials.nome-harmonisys', ['altura' => '1.5rem'])</a><nav aria-label="Principal"><a href="#cuidado">O cuidado</a><a href="#dia">O dia a dia</a><a href="#tudo">Recursos</a><a href="#duvidas">Dúvidas</a><a class="bt" href="{{ $entrar }}">Entrar</a></nav></div></header>
<main>
<section class="hero">
<div class="cp"><h1>Beleza é cuidar de cada detalhe</h1>
<div class="cena">@include('site.flor', ['classe' => 'flor', 'id' => 'topo', 'anima' => true])<img class="rs" src="{{ asset('img/site/rosto.webp') }}" srcset="{{ asset('img/site/rosto-560.webp') }} 560w, {{ asset('img/site/rosto.webp') }} 880w" sizes="(max-width: 1080px) 430px, 540px" width="880" height="1096" fetchpriority="high" alt="Mulher de frente, com pétalas abertas ao redor"></div>
<div class="lado"><p class="s">Você cuida das pessoas. O Harmonisys, sistema para clínicas de estética e saúde, cuida da agenda, das fichas, dos retornos e das contas.</p><div class="acoes">@if ($contato)<a class="bt" href="{{ $contato }}" target="_blank" rel="noopener">Fale conosco</a>@endif<a class="bt l" href="{{ $entrar }}">Já sou cliente</a></div></div>
<div class="v v1"><div class="li"><span class="av">HM</span><div><b>Helena Martins</b><small>Limpeza de pele, 14h</small></div></div><div class="li"><small>Próxima paciente</small><span class="sl ok">Confirmada</span></div></div>
<div class="v v3"><div class="li"><span class="av">BC</span><div><b>Beatriz Costa</b><small>Hora do retorno da toxina</small></div></div><div class="li"><small>Mensagem pronta</small><span class="sl p">Chamar</span></div></div></div>
</section>
<section class="sec" id="cuidado">
<div class="wrap"><h2 class="meio">Antes, durante e depois do atendimento</h2>
<div class="tres"><div><div class="lente"><img src="{{ asset('img/site/olhar.webp') }}" alt="" width="480" height="480" loading="lazy"></div><h3>Antes, conhecer</h3><p>Anamnese, alergias e medicamentos na ficha. O termo é assinado na própria tela.</p></div><div><div class="lente l2"><img src="{{ asset('img/site/testa.webp') }}" alt="" width="480" height="480" loading="lazy"><i style="left:22%;top:40%">2</i><i style="left:46%;top:31%">2</i><i style="left:69%;top:40%">2</i></div><h3>Durante, registrar</h3><p>Marque os pontos no mapa de aplicação, com produto, lote e unidades.</p></div><div><div class="lente"><img src="{{ asset('img/site/labios.webp') }}" alt="" width="480" height="480" loading="lazy"></div><h3>Depois, acompanhar</h3><p>O que foi feito, com qual produto e quando voltar. Está tudo na ficha.</p></div></div></div>
</section>
<section class="sec dia" id="dia">
<div class="wrap">
<div class="int"><h2>Mais tempo olhando para o paciente, menos para a papelada</h2></div>
<div class="ln"><div><h3>O dia já começa organizado</h3><p>Ao abrir o sistema, você vê quem vem agora, quem vem depois e o que ficou pendente. Terminou o atendimento? Um toque em Realizado e pronto.</p></div><div class="q">@include('site.flor', ['classe' => 'pq', 'id' => 'q1'])<div class="v"><div class="li"><span class="av">HM</span><div><b>Helena Martins</b><small>14h, limpeza de pele</small></div><span class="sl p">Realizado</span></div><div class="li"><span class="av">RA</span><div><b>Renata Alves</b><small>15h, avaliação inicial</small></div><span class="sl">Agendada</span></div><div class="li"><span class="av">LP</span><div><b>Lívia Prado</b><small>16h, toxina botulínica</small></div><span class="sl">Agendada</span></div></div></div></div>
<div class="ln"><div><h3>Ninguém esquece de voltar</h3><p>Cada procedimento tem seu tempo de manutenção. Quando chega a hora, o nome aparece na lista e a mensagem de WhatsApp já vem escrita. Você só confere e envia.</p></div><div class="q b">@include('site.flor', ['classe' => 'pq', 'id' => 'q2'])<div class="v"><b>Beatriz Costa</b><small>Toxina botulínica, há 4 meses</small><p class="bal" style="color:var(--ink)">Oi, Beatriz! Já está na época do seu retorno. Vamos escolher um horário?</p><span class="sl ok">Abrir no WhatsApp</span></div></div></div>
<div class="ln"><div><h3>As contas claras no fim do mês</h3><p>Vendas, parcelas, pacotes, comissões e contas a pagar no mesmo lugar. Você sabe quanto entrou, quanto saiu e quanto sobrou.</p></div><div class="q c">@include('site.flor', ['classe' => 'pq', 'id' => 'q3'])<div class="v"><b>Resultado do mês</b><div class="bar"><div style="--w:100%;--c:#dca18a"><span>Recebido</span><b>R$ 24.000</b></div><div style="--w:60%;--c:#a99b98"><span>Pago</span><b>R$ 14.400</b></div><div style="--w:40%;--c:#322d30"><span>Sobrou</span><b>R$ 9.600</b></div></div></div></div></div>
</div>
</section>
<section class="sec tudo" id="tudo">
<div class="wrap">
<div class="int"><h2>Do primeiro “oi” ao próximo retorno</h2></div>
<div class="gr">
<div><h3>Receber</h3><ul><li>Agenda em calendário</li><li>Cadastro com nome e WhatsApp</li><li>Portal do paciente</li><li>Confirmação de presença</li></ul></div>
<div><h3>Atender</h3><ul><li>Fichas de anamnese</li><li>Termo assinado na tela</li><li>Mapa de aplicação</li><li>Exames e suplementação</li></ul></div>
<div><h3>Acompanhar</h3><ul><li>Retornos e manutenção</li><li>Pacotes de sessões</li><li>Mensagens prontas</li><li>Aniversariantes do mês</li></ul></div>
<div><h3>Administrar</h3><ul><li>Vendas e parcelas</li><li>Comissões da equipe</li><li>Compras, estoque e lotes</li><li>12 relatórios para baixar</li></ul></div></div></div>
</section>
<section class="sec link">
<div class="wrap"><div><h2>Um link, e o paciente resolve</h2><p>Sem baixar aplicativo e sem criar senha.</p></div><ul><li><b>Confirma a presença</b> com um toque.</li><li><b>Pede para remarcar</b> quando não puder ir.</li><li><b>Envia os exames</b> pelo celular.</li></ul></div>
</section>
<section class="sec seg">
<div class="wrap"><h2>Cuidado também com os dados de quem confia em você</h2><dl><div><dt>Cada clínica vê só o que é seu</dt><dd>Os dados de uma clínica ficam separados dos dados das outras.</dd></div><div><dt>Cada pessoa vê só o que precisa</dt><dd>Administrador, profissional e recepção têm acessos diferentes.</dd></div><div><dt>Consentimento registrado</dt><dd>O termo aceito e a assinatura ficam guardados na ficha do paciente.</dd></div></dl></div>
</section>
<section class="sec faq" id="duvidas">
<div class="wrap"><h2>Dúvidas comuns</h2>@foreach ($duvidas as $pergunta => $resposta)<details><summary>{{ $pergunta }}</summary><p>{{ $resposta }}</p></details>@endforeach</div>
</section>
<section class="fim" id="contato">
<div class="wrap"><h2>Deixe a sua clínica florescer</h2><div class="acoes">@if ($contato)<a class="bt" href="{{ $contato }}" target="_blank" rel="noopener">Fale conosco</a>@endif<a class="bt l" href="{{ $entrar }}">Entrar</a></div></div>@include('site.flor', ['classe' => 'flor', 'id' => 'fim'])
</section></main>
<footer>
<div class="wrap">@include('partials.nome-harmonisys', ['altura' => '1.2rem'])<span class="nota">Estética &amp; Saúde. Nomes e valores das telas são exemplos.</span><a href="{{ $entrar }}">Entrar</a></div></footer>
<script>{const t=document.querySelector('.topo'),f=()=>t.classList.toggle('r',scrollY>8);addEventListener('scroll',f,{passive:true});f()}</script>
</body>
</html>
