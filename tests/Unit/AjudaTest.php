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

it('separa a introdução das notas e entrega o HTML de cada versão', function () {
    $n = new NotasDaVersao("# Notas\n\nintro\n\n## 1.2.0 — 22/10/2026\n\n- **A** nova\n\n## 1.1.0 — 20/10/2026\n\n- B\n");

    expect($n->introducao())->toContain('intro')->not->toContain('Notas')
        ->and($n->html('1.2.0'))->toContain('<strong>A</strong>')
        ->and(array_column($n->versoes(), 'numero'))->toBe(['1.2.0', '1.1.0']);
});
