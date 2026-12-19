<?php

namespace App\Support;

use Filament\Support\RawJs;

/** Máscaras de digitação (aplicadas enquanto a pessoa digita) que mudam conforme a quantidade de dígitos. */
class Mascaras
{
    /** (99) 9999-9999 para fixo e (99) 99999-9999 para celular. */
    public static function telefone(): RawJs
    {
        return RawJs::make(<<<'JS'
            $input.replace(/\D/g, '').length > 10 ? '(99) 99999-9999' : '(99) 9999-9999'
            JS);
    }

    /** CPF (11 dígitos) ou CNPJ (14 dígitos), conforme o que for digitado. */
    public static function documento(): RawJs
    {
        return RawJs::make(<<<'JS'
            $input.replace(/\D/g, '').length > 11 ? '99.999.999/9999-99' : '999.999.999-99'
            JS);
    }
}
