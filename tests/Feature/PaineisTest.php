<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\StatusConta;
use App\Domain\Plataforma\Models\AdministradorPlataforma;

require_once __DIR__.'/../Support.php';

it('mostra as telas de entrada dos dois painéis', function (string $url) {
    $this->get($url)->assertOk();
})->with(['/login', '/plataforma/login']);

it('carrega as telas da clínica para um usuário logado', function (string $url) {
    $user = criarUsuario(criarConta());

    $this->actingAs($user)->get($url)->assertOk();
})->with(['/inicio', '/pacientes', '/pacientes/novo', '/atendimentos', '/atendimentos/novo', '/procedimentos', '/procedimentos/novo', '/equipe', '/ajuda', '/notas-da-versao', '/fichas', '/fichas/nova', '/configurar-fichas', '/modelos-de-ficha', '/modelos-de-ficha/novo', '/vendas', '/vendas/nova', '/a-receber', '/formas-de-pagamento', '/pacotes', '/pacotes/novo', '/compras', '/compras/nova', '/fornecedores', '/fornecedores/novo', '/estoque', '/a-pagar', '/a-pagar/nova', '/categorias-de-despesa', '/categorias-de-despesa/nova', '/resultado', '/comissoes', '/regras-de-comissao', '/regras-de-comissao/nova', '/notas-fiscais', '/configuracao-fiscal']);

it('manda visitante sem login para a entrada', function () {
    $this->get('/pacientes')->assertRedirect('/login');
});

it('bloqueia o acesso de clínica suspensa', function () {
    $user = criarUsuario(criarConta('Suspensa', StatusConta::Suspensa));

    $this->actingAs($user)->get('/inicio')->assertRedirect('/login');
    $this->assertGuest();
});

it('esconde a equipe de quem não é administrador', function () {
    $user = criarUsuario(criarConta(), PapelUsuario::Recepcao);

    $this->actingAs($user)->get('/equipe')->assertForbidden();
});

it('mostra o menu flutuante só com o que o usuário pode abrir', function (PapelUsuario $papel, array $mostra, array $esconde) {
    $html = $this->actingAs(criarUsuario(criarConta(), $papel))->get('/inicio')
        ->assertOk()->assertSee('<nav class="es-dock"', false)->getContent();
    $menu = str($html)->after('<nav class="es-dock"')->before('</nav>')->toString();

    expect($menu)->toContain(...$mostra);

    foreach ($esconde as $texto) {
        expect($menu)->not->toContain($texto);
    }
})->with([
    'admin' => [PapelUsuario::Admin, ['Agenda', 'Pacientes', 'Fichas', 'Mapa', 'Administração', '/equipe', '/atendimentos/novo'], []],
    'recepção' => [PapelUsuario::Recepcao, ['Agenda', 'Pacientes', '/vendas'], ['/equipe']],
]);

it('não mostra o menu flutuante a quem não entrou', function () {
    $this->get('/login')->assertOk()->assertDontSee('class="es-dock"', false);
});

it('não deixa usuário da clínica entrar no backoffice', function () {
    $user = criarUsuario(criarConta());

    $this->actingAs($user)->get('/plataforma')->assertRedirect();
    $this->actingAs($user)->get('/plataforma/clinicas')->assertRedirect();
});

it('carrega as telas do backoffice para o administrador da plataforma', function (string $url) {
    $admin = AdministradorPlataforma::create(['name' => 'Admin', 'email' => 'admin@plataforma.test', 'password' => 'senha-de-teste']);

    $this->actingAs($admin, 'plataforma')->get($url)->assertOk();
})->with(['/plataforma', '/plataforma/clinicas', '/plataforma/clinicas/novo', '/plataforma/planos', '/plataforma/planos/novo', '/plataforma/pagina-inicial']);
