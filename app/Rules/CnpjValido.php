<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** CNPJ com ou sem máscara, inclusive o alfanumérico (letras nas 12 primeiras posições, desde julho/2026). */
class CnpjValido implements ValidationRule
{
    public static function valido(?string $valor): bool
    {
        $cnpj = strtoupper((string) preg_replace('/[.\/\-\s]/', '', (string) $valor));

        if (! preg_match('/^[A-Z0-9]{12}\d{2}$/', $cnpj) || preg_match('/^(.)\1{13}$/', $cnpj)) {
            return false;
        }

        foreach ([12, 13] as $tamanho) {
            $soma = 0;

            for ($i = 0; $i < $tamanho; $i++) {
                // Valor do caractere = código ASCII - 48; pesos 2 a 9, da direita para a esquerda.
                $soma += (ord($cnpj[$i]) - 48) * (($tamanho - 1 - $i) % 8 + 2);
            }

            if ((int) $cnpj[$tamanho] !== ($soma % 11 < 2 ? 0 : 11 - $soma % 11)) {
                return false;
            }
        }

        return true;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (filled($value) && ! self::valido($value)) {
            $fail('Esse CNPJ não parece correto. Confira.');
        }
    }
}
