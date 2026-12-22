<?php

use App\Domain\Cofre\Cofre;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Cofre\SegredoIndisponivel;
use App\Domain\Contas\ContaAtual;

require_once __DIR__.'/../Support.php';
require_once __DIR__.'/../CofreSupport.php';

beforeEach(function () {
    cofreDeTeste();
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
});

it('guarda e, só com a chave privada, abre', function () {
    $c = Cofre::guardar(Credencial::CSC, 'segredo-123', $this->user);
    expect(Cofre::abrir($c))->toBe('segredo-123')->and($c->toJson())->not->toContain($c->selado)->and($c->selado)->not->toContain('segredo');

    config(['cofre.privada_arquivo' => '/nao/existe']); // como no app
    $novo = Cofre::guardar(Credencial::CSC, 'outro', $this->user);
    expect(fn () => Cofre::abrir($novo))->toThrow(SegredoIndisponivel::class)
        ->and(Credencial::ativas()->pluck('id')->all())->toBe([$novo->id]);
});

it('segredo movido de clínica ou de tipo não abre', function () {
    $outra = criarConta('Outra');
    $deFora = app(ContaAtual::class)->comoConta($outra, fn () => Cofre::guardar(Credencial::CSC, 'de fora', criarUsuario($outra)));
    $meu = Cofre::guardar(Credencial::CSC, 'meu', $this->user);

    $meu->selado = $deFora->selado;
    expect(fn () => Cofre::abrir($meu))->toThrow(SegredoIndisponivel::class);

    $outroTipo = Cofre::guardar(Credencial::CERTIFICADO, 'pfx', $this->user);
    $outroTipo->tipo = Credencial::CSC;
    expect(fn () => Cofre::abrir($outroTipo))->toThrow(SegredoIndisponivel::class);
});
