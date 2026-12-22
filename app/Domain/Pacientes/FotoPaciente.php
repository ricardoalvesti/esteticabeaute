<?php

namespace App\Domain\Pacientes;

use App\Domain\Pacientes\Models\Paciente;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Foto do paciente: recorta em quadrado, reduz e guarda como JPEG no disco privado "docs" (nunca público).
 * O arquivo só sai por rotas autenticadas (equipe) ou pelo portal do próprio paciente.
 */
class FotoPaciente
{
    public const LADO = 512;

    public const MAX_BYTES = 8 * 1024 * 1024;

    public static function salvar(Paciente $paciente, UploadedFile $arquivo): void
    {
        $jpeg = self::prepararJpeg((string) file_get_contents($arquivo->getRealPath()));

        $anterior = $paciente->foto_path;
        $caminho = 'fotos/'.$paciente->conta_id.'/'.str()->random(40).'.jpg';
        Storage::disk('docs')->put($caminho, $jpeg);

        $paciente->forceFill([
            'foto_path' => $caminho,
            'foto_autorizada_em' => $paciente->foto_autorizada_em ?? now(),
            'foto_atualizada_em' => now(),
        ])->saveQuietly();

        if ($anterior) {
            Storage::disk('docs')->delete($anterior);
        }
    }

    public static function remover(Paciente $paciente): void
    {
        if ($paciente->foto_path) {
            Storage::disk('docs')->delete($paciente->foto_path);
        }

        $paciente->forceFill(['foto_path' => null, 'foto_atualizada_em' => now()])->saveQuietly();
    }

    /** Recorte quadrado central, reduzido para LADO x LADO, em JPEG. Recusa o que não for imagem decodificável. */
    public static function prepararJpeg(string $bytes): string
    {
        [$origem, $w, $h] = self::decodificar($bytes);
        $lado = min($w, $h);
        $destino = imagecreatetruecolor(self::LADO, self::LADO);
        imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));
        imagecopyresampled($destino, $origem, 0, 0, intdiv($w - $lado, 2), intdiv($h - $lado, 2), self::LADO, self::LADO, $lado, $lado);

        ob_start();
        imagejpeg($destino, null, 85);

        return (string) ob_get_clean();
    }

    /**
     * Confere e decodifica uma foto enviada, já na orientação certa.
     *
     * @return array{0: \GdImage, 1: int, 2: int} imagem, largura e altura
     */
    public static function decodificar(string $bytes): array
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new InvalidArgumentException('A imagem está vazia ou é grande demais.');
        }

        $info = @getimagesizefromstring($bytes);

        // Evita imagens gigantes que estourariam a memória ao decodificar.
        if (! $info || $info[0] < 32 || $info[1] < 32 || $info[0] * $info[1] > 40_000_000 || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new InvalidArgumentException('Envie uma foto JPG, PNG ou WEBP.');
        }

        $origem = @imagecreatefromstring($bytes);

        if (! $origem) {
            throw new InvalidArgumentException('Não foi possível ler a imagem.');
        }

        $origem = self::corrigirOrientacao($origem, $bytes, $info[2]);

        return [$origem, imagesx($origem), imagesy($origem)];
    }

    private static function corrigirOrientacao(\GdImage $img, string $bytes, int $tipo): \GdImage
    {
        if ($tipo !== IMAGETYPE_JPEG || ! function_exists('exif_read_data')) {
            return $img;
        }

        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $graus = match ($exif['Orientation'] ?? 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($graus === 0) {
            return $img;
        }

        return imagerotate($img, $graus, 0) ?: $img;
    }

    /** Círculo com as iniciais, usado quando não há foto (e em tabelas, que precisam de uma URL de imagem). */
    public static function avatarIniciais(string $nome): string
    {
        $partes = preg_split('/\s+/u', trim($nome)) ?: [];
        $ini = mb_strtoupper(mb_substr($partes[0] ?? '?', 0, 1).(count($partes) > 1 ? mb_substr(end($partes), 0, 1) : ''));
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f1e0d9"/><stop offset="1" stop-color="#dfb5a3"/></linearGradient></defs>'
            .'<rect width="64" height="64" fill="url(#g)"/><text x="32" y="41" font-family="Arial,sans-serif" font-size="26" font-weight="700" fill="#322d30" text-anchor="middle">'.e($ini).'</text></svg>';

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
