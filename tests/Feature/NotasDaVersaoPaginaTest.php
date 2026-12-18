<?php

use App\Domain\Ajuda\NotasDaVersao as Notas;
use App\Domain\Contas\ContaAtual;
use App\Filament\Clinica\Pages\NotasDaVersao;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/../Support.php';

beforeEach(function () {
    $conta = criarConta();
    $user = criarUsuario($conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    $this->actingAs($user);
    app(ContaAtual::class)->definirId($user->conta_id);
});

it('abre na versão mais nova e troca para a escolhida', function () {
    $v = Notas::padrao()->versoes();

    Livewire::test(NotasDaVersao::class)->assertOk()
        ->assertSee('Liberada em '.$v[0]['data'])
        ->set('versao', $v[count($v) - 1]['numero'])
        ->assertSeeHtml('ajuda-item-ativo');
});

it('a busca avisa quando nada é encontrado', function () {
    Livewire::test(NotasDaVersao::class)
        ->set('busca', 'zzzz-nao-existe')
        ->assertSee('Nada encontrado');
});

it('navega para a versão anterior e de volta para a mais nova', function () {
    $v = Notas::padrao()->versoes();

    $pagina = Livewire::test(NotasDaVersao::class);
    expect($pagina->instance()->getVizinhas()['anterior']['numero'])->toBe($v[1]['numero']);

    $pagina->call('irPara', $v[1]['numero']);
    expect($pagina->instance()->getVizinhas()['proxima']['numero'])->toBe($v[0]['numero']);
});
