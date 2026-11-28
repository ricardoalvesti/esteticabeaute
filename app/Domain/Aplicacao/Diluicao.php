<?php

namespace App\Domain\Aplicacao;

/**
 * Conta de diluição: só aritmética. Não sugere dose nem diluição; os valores vêm do profissional.
 * Considera seringa de 1 mL com 100 marcas (seringa de insulina), a mais usada para esse fim.
 */
class Diluicao
{
    public function __construct(
        public readonly float $frascoUnidades,
        public readonly float $diluenteMl,
    ) {
    }

    public static function tente(mixed $frascoUnidades, mixed $diluenteMl): ?self
    {
        $u = self::numero($frascoUnidades);
        $ml = self::numero($diluenteMl);

        return $u > 0 && $ml > 0 ? new self($u, $ml) : null;
    }

    /** Unidades por mL de solução. */
    public function concentracao(): float
    {
        return $this->frascoUnidades / $this->diluenteMl;
    }

    /** Unidades em 0,1 mL (uma marca de 10 na seringa). */
    public function unidadesPorDecimoMl(): float
    {
        return $this->concentracao() / 10;
    }

    /** Volume em mL para uma dose em unidades. */
    public function volumeMl(float $unidades): float
    {
        return $unidades / $this->concentracao();
    }

    /** Marcas na seringa de 1 mL / 100 marcas para a dose. */
    public function marcasSeringa(float $unidades): float
    {
        return $this->volumeMl($unidades) * 100;
    }

    /** Quantas doses desse tamanho o frasco rende. */
    public function dosesPorFrasco(float $unidades): float
    {
        return $unidades > 0 ? $this->frascoUnidades / $unidades : 0;
    }

    public static function numero(mixed $valor): float
    {
        if (is_string($valor)) {
            $valor = str_replace(',', '.', trim($valor));
        }

        return is_numeric($valor) ? (float) $valor : 0.0;
    }

    /** Formata para a tela: 2 casas, vírgula, sem zeros inúteis. */
    public static function formatar(float $n, int $casas = 2): string
    {
        return rtrim(rtrim(number_format($n, $casas, ',', '.'), '0'), ',');
    }
}
