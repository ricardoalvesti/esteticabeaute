<?php

namespace App\Domain\Fichas;

use App\Domain\Pacientes\FotoPaciente;

/** Foto da etiqueta do produto: mantém a proporção (precisa dar para ler), reduzida e em JPEG. */
class EtiquetaImagem
{
    public const LADO_MAXIMO = 1000;

    public static function preparar(string $bytes): string
    {
        [$origem, $w, $h] = FotoPaciente::decodificar($bytes);
        $escala = min(1, self::LADO_MAXIMO / max($w, $h));
        $destino = imagecreatetruecolor(max(1, (int) round($w * $escala)), max(1, (int) round($h * $escala)));
        imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));
        imagecopyresampled($destino, $origem, 0, 0, 0, 0, imagesx($destino), imagesy($destino), $w, $h);

        ob_start();
        imagejpeg($destino, null, 85);

        return (string) ob_get_clean();
    }
}
