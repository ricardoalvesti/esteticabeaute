<?php

namespace App\Support;

/** Dinheiro em centavos inteiros. O banco guarda `decimal(12,2)`; nenhuma conta passa por float. */
class Dinheiro
{
    /** Texto digitado em português: ponto é milhar, vírgula é decimal. */
    public static function doCampo(?string $texto): int
    {
        [$inteiro, $decimal] = array_pad(explode(',', (string) $texto, 2), 2, '');

        return self::montar($inteiro, $decimal, str_contains($inteiro, '-'));
    }

    /** Valor vindo do banco: ponto é decimal. */
    public static function doBanco(string|int|null $decimal): int
    {
        [$inteiro, $fracao] = array_pad(explode('.', (string) $decimal, 2), 2, '');

        return self::montar($inteiro, $fracao, str_contains($inteiro, '-'));
    }

    public static function paraBanco(int $centavos): string
    {
        return ($centavos < 0 ? '-' : '').intdiv(abs($centavos), 100).'.'.self::fracao($centavos);
    }

    public static function paraCampo(int $centavos): string
    {
        return ($centavos < 0 ? '-' : '').number_format(intdiv(abs($centavos), 100), 0, ',', '.').','.self::fracao($centavos);
    }

    public static function formatar(int $centavos): string
    {
        return 'R$ '.self::paraCampo($centavos);
    }

    /** Percentual sobre o valor, com meio centavo arredondado para cima. */
    public static function percentual(int $centavos, string $percentual): int
    {
        return intdiv($centavos * self::doBanco($percentual) + 5000, 10000);
    }

    private static function montar(string $inteiro, string $fracao, bool $negativo): int
    {
        $valor = (int) preg_replace('/\D/', '', $inteiro) * 100
            + (int) substr(str_pad(preg_replace('/\D/', '', $fracao), 2, '0'), 0, 2);

        return $negativo ? -$valor : $valor;
    }

    private static function fracao(int $centavos): string
    {
        return str_pad((string) (abs($centavos) % 100), 2, '0', STR_PAD_LEFT);
    }
}
