<?php

namespace App\Domain\Acesso;

/** O documento que acompanha o nome de quem assina: conselho de classe e CPF, só com o que estiver preenchido. */
class DocumentoProfissional
{
    public static function montar(?string $conselho, ?string $numero, ?string $cpf): ?string
    {
        $digitos = preg_replace('/\D/', '', (string) $cpf);
        $cpf = strlen($digitos) === 11 ? preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $digitos) : null;

        $partes = array_filter([trim($conselho.' '.$numero), $cpf ? 'CPF '.$cpf : null]);

        return $partes ? implode(' · ', $partes) : null;
    }
}
