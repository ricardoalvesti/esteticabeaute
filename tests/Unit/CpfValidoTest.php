<?php

use App\Rules\CpfValido;

it('aceita CPF válido com ou sem máscara', function (string $cpf) {
    expect(CpfValido::valido($cpf))->toBeTrue();
})->with(['529.982.247-25', '52998224725']);

it('recusa CPF inválido', function (?string $cpf) {
    expect(CpfValido::valido($cpf))->toBeFalse();
})->with(['529.982.247-24', '111.111.111-11', '123', 'abc']);
