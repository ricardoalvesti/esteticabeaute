<?php

namespace App\Support;

class CsvSeguro
{
    /** Texto digitado não pode virar fórmula na planilha. Valor negativo em reais passa como está. */
    public static function texto(string $texto): string
    {
        return preg_match('/^[=+\-@\t\r]/', $texto) && ! preg_match('/^-?[\d.]+,\d{2}$/', $texto) ? "'".$texto : $texto;
    }
}
