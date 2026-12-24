<?php

namespace App\Domain\Contas;

use App\Domain\Contas\Models\Conta;
use App\Domain\Pacientes\FotoPaciente;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/** Logo que sai nos documentos: a da clínica, no disco privado "docs", ou a do sistema. */
class LogoDaClinica
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    private const LARGURA = 600;

    private const ALTURA = 240;

    /** Embutida no documento: o conversor de PDF não busca nada na rede. */
    public static function dataUri(Conta $conta): string
    {
        return ($conta->usa_logo_propria ? self::propria($conta) : null) ?? self::doSistema();
    }

    public static function propria(Conta $conta): ?string
    {
        $bytes = $conta->logo_path ? Storage::disk('docs')->get($conta->logo_path) : null;

        return $bytes ? self::embutir($bytes) : null;
    }

    public static function doSistema(): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode((string) file_get_contents(public_path('img/logo.svg')));
    }

    public static function embutir(string $png): string
    {
        return 'data:image/png;base64,'.base64_encode($png);
    }

    public static function salvar(Conta $conta, string $bytes): void
    {
        $png = self::preparar($bytes);
        $anterior = $conta->logo_path;
        $caminho = 'logos/'.$conta->id.'/'.str()->random(40).'.png';
        Storage::disk('docs')->put($caminho, $png);
        $conta->update(['logo_path' => $caminho, 'usa_logo_propria' => true]);

        if ($anterior) {
            Storage::disk('docs')->delete($anterior);
        }
    }

    public static function remover(Conta $conta): void
    {
        $anterior = $conta->logo_path;
        $conta->update(['logo_path' => null, 'usa_logo_propria' => false]);

        if ($anterior) {
            Storage::disk('docs')->delete($anterior);
        }
    }

    /** Refaz a imagem em PNG, reduzida e inteira, com o fundo transparente se houver. */
    public static function preparar(string $bytes): string
    {
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('A imagem passa de 2 MB. Envie uma menor.');
        }

        if (! in_array(@getimagesizefromstring($bytes)[2] ?? null, [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw new InvalidArgumentException('Envie a logo em PNG ou JPG.');
        }

        [$origem, $w, $h] = FotoPaciente::decodificar($bytes);
        $escala = min(1, self::LARGURA / $w, self::ALTURA / $h);
        $largura = max(1, (int) round($w * $escala));
        $altura = max(1, (int) round($h * $escala));

        $destino = imagecreatetruecolor($largura, $altura);
        imagealphablending($destino, false);
        imagesavealpha($destino, true);
        imagecopyresampled($destino, $origem, 0, 0, 0, 0, $largura, $altura, $w, $h);

        ob_start();
        imagepng($destino);

        return (string) ob_get_clean();
    }
}
