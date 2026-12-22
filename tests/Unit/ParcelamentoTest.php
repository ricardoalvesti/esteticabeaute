<?php

use App\Domain\Financeiro\Parcelamento;
use Illuminate\Support\Carbon;

it('divide sem perder centavo', function () {
    expect(Parcelamento::dividir(10000, 3))->toBe([3334, 3333, 3333])
        ->and(Parcelamento::dividir(20000, 3))->toBe([6667, 6667, 6666]);
});

it('recusa menos de uma parcela', fn () => Parcelamento::dividir(100, 0))->throws(InvalidArgumentException::class);

it('não pula fevereiro', function () {
    $datas = array_map(fn ($d) => $d->format('d/m/Y'), Parcelamento::vencimentos(Carbon::parse('2027-01-31'), 3));
    expect($datas)->toBe(['31/01/2027', '28/02/2027', '31/03/2027']);
});
