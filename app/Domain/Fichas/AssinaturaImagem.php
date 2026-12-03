<?php

namespace App\Domain\Fichas;

use App\Domain\Fichas\Exceptions\FichaInvalida;
use Illuminate\Support\Facades\Storage;

/** Assinatura desenhada na tela: PNG conferido e guardado no disco privado "docs". */
class AssinaturaImagem
{
    public const MAX_BYTES = 300 * 1024;

    private const PREFIXO = 'data:image/png;base64,';

    /** Mínimo de pixels desenhados para não aceitar um quadro vazio ou um toque sem querer. */
    private const MIN_TRACO = 200;

    public static function salvar(string $dataUrl, int $contaId): string
    {
        $bytes = self::conferir($dataUrl);
        $caminho = 'assinaturas/'.$contaId.'/'.str()->random(40).'.png';
        Storage::disk('docs')->put($caminho, $bytes);

        return $caminho;
    }

    public static function conferir(string $dataUrl): string
    {
        if (! str_starts_with($dataUrl, self::PREFIXO)) {
            throw new FichaInvalida('Assine no quadro antes de continuar.');
        }

        $bytes = (string) base64_decode(substr($dataUrl, strlen(self::PREFIXO)), true);

        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new FichaInvalida('Não foi possível ler a assinatura. Limpe o quadro e assine de novo.');
        }

        $info = @getimagesizefromstring($bytes);

        if (! $info || $info[2] !== IMAGETYPE_PNG || min($info[0], $info[1]) < 100 || max($info[0], $info[1]) > 2000) {
            throw new FichaInvalida('Não foi possível ler a assinatura. Limpe o quadro e assine de novo.');
        }

        $img = @imagecreatefromstring($bytes);

        if (! $img || ! self::temTraco($img)) {
            throw new FichaInvalida('O quadro está vazio. Assine com o dedo antes de continuar.');
        }

        return $bytes;
    }

    private static function temTraco(\GdImage $img): bool
    {
        imagepalettetotruecolor($img);
        $achados = 0;

        for ($y = 0, $h = imagesy($img); $y < $h; $y++) {
            for ($x = 0, $w = imagesx($img); $x < $w; $x++) {
                $c = imagecolorat($img, $x, $y);
                $transparencia = ($c >> 24) & 0x7F;
                $claridade = (((($c >> 16) & 0xFF) + (($c >> 8) & 0xFF) + ($c & 0xFF)) / 3);

                if ($transparencia < 64 && $claridade < 200 && ++$achados >= self::MIN_TRACO) {
                    return true;
                }
            }
        }

        return false;
    }
}
