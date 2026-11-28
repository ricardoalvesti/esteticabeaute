<?php

use App\Domain\Ajuda\Manual;
use App\Domain\Ajuda\NotasDaVersao;

it('divide o manual em seções e encontra termos', function () {
    $manual = Manual::padrao();

    expect($manual->secoes())->not->toBeEmpty()
        ->and($manual->buscar('WhatsApp'))->not->toBeEmpty();
});

it('lê a versão atual das notas da versão', function () {
    $atual = NotasDaVersao::padrao()->atual();

    expect($atual)->not->toBeNull()
        ->and($atual['numero'])->toMatch('/^\d+\.\d+\.\d+$/');
});
