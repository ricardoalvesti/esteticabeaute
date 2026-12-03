<?php

use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\Ficha;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Pacientes\Models\Paciente;

require_once __DIR__.'/Support.php';

/** PNG em data URL, com um traço (ou vazio), como o quadro de assinatura envia. */
function assinaturaPng(bool $comTraco = true, int $largura = 400, int $altura = 150): string
{
    $img = imagecreatetruecolor($largura, $altura);
    imagealphablending($img, false);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));

    if ($comTraco) {
        imagesetthickness($img, 3);
        imageline($img, 10, 10, $largura - 10, $altura - 10, imagecolorallocate($img, 20, 20, 20));
    }

    imagesavealpha($img, true);
    ob_start();
    imagepng($img);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

/** Ficha com todas as perguntas respondidas "não", pronta para assinar. */
function fichaPronta($conta, string $chave = 'toxina', ?array $produto = null): Ficha
{
    $user = criarUsuario($conta);

    return comoConta($conta, function () use ($chave, $produto, $user) {
        $p = Paciente::create(['nome' => 'Ana Teste', 'data_nascimento' => '1990-01-01']);
        $f = FichaFluxo::criar($p, FichaModelo::where('chave', $chave)->firstOrFail(), null, $user);
        $respostas = collect($f->copia_modelo['perguntas'])->where('tipo', 'sim_nao')->mapWithKeys(fn ($q) => [$q['id'] => ['v' => 'nao']])->all();

        return FichaFluxo::salvarRespostas($f, $respostas, $f->copia_modelo['opcoes'][0]['nome'] ?? null, $produto);
    });
}

function assinar($conta, Ficha $f, array $aceites = ['termo' => true, 'cuidados' => true], ?string $png = null, ?string $selo = null): Ficha
{
    $user = criarUsuario($conta);

    return comoConta($conta, fn () => FichaFluxo::assinar($f, $selo ?? FichaFluxo::selo($f->fresh()), $aceites, $png ?? assinaturaPng(), $user, '127.0.0.1', 'Teste'));
}
