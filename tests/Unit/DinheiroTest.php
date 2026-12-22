<?php

use App\Support\Dinheiro;

it('lê o valor digitado', fn (string $t, int $c) => expect(Dinheiro::doCampo($t))->toBe($c))
    ->with([['1.234', 123400], ['1.234,56', 123456], ['0,5', 50], ['180', 18000], ['', 0], ['R$ 10,00', 1000]]);

it('vai e volta do banco', function () {
    expect(Dinheiro::doBanco('180.50'))->toBe(18050)
        ->and(Dinheiro::doBanco(null))->toBe(0)
        ->and(Dinheiro::doBanco('180'))->toBe(18000)
        ->and(Dinheiro::paraBanco(5))->toBe('0.05')
        ->and(Dinheiro::paraCampo(123456))->toBe('1.234,56')
        ->and(Dinheiro::formatar(123456))->toBe('R$ 1.234,56');
});

it('calcula a taxa', function () {
    expect(Dinheiro::percentual(10000, '3.49'))->toBe(349)
        ->and(Dinheiro::percentual(50, '1.00'))->toBe(1);
});
