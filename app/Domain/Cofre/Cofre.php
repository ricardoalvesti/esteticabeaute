<?php

namespace App\Domain\Cofre;

use App\Domain\Cofre\Models\CofreChave;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * Segredos das clínicas. Quem tem só a chave pública (o app) grava e não consegue reler; só quem tem a
 * privada (o worker) abre. Cada segredo leva dentro a clínica e o tipo, conferidos na abertura.
 */
class Cofre
{
    public static function guardar(string $tipo, #[SensitiveParameter] string $segredo, User $autor, ?string $titular = null, ?Carbon $validade = null): Credencial
    {
        return DB::transaction(function () use ($tipo, $segredo, $autor, $titular, $validade) {
            $contaId = app(ContaAtual::class)->exigir();
            Conta::query()->whereKey($contaId)->lock('for no key update')->first();

            $chave = CofreChave::query()->first();

            // A chave mestra mudou (perdida ou trocada): o que foi selado com a antiga não abre mais.
            if ($chave && $chave->mestra !== hash('sha256', self::publicaMestra())) {
                Credencial::query()->ativas()->update(['revogada_em' => now(), 'revogada_por' => $autor->id]);
                $chave->delete();
                $chave = null;
            }

            $chave ??= self::criarChave();
            $selado = sodium_crypto_box_seal(
                json_encode(['c' => $contaId, 't' => $tipo, 's' => base64_encode($segredo)]),
                base64_decode($chave->publica),
            );

            Credencial::query()->ativas()->where('tipo', $tipo)->update(['revogada_em' => now(), 'revogada_por' => $autor->id]);

            return Credencial::create([
                'tipo' => $tipo, 'selado' => base64_encode($selado), 'titular' => $titular,
                'valido_ate' => $validade, 'criada_por' => $autor->id,
            ]);
        });
    }

    public static function abrir(Credencial $credencial): string
    {
        $chave = CofreChave::query()->firstOrFail();
        $privadaDaClinica = sodium_crypto_box_seal_open(base64_decode($chave->privada_selada), self::parMestre());

        if ($privadaDaClinica === false) {
            throw new SegredoIndisponivel('A chave mestra não abre o cofre desta clínica.');
        }

        $aberto = sodium_crypto_box_seal_open(
            base64_decode($credencial->selado),
            sodium_crypto_box_keypair_from_secretkey_and_publickey($privadaDaClinica, base64_decode($chave->publica)),
        );
        $dados = $aberto === false ? null : json_decode($aberto, true);

        if (($dados['c'] ?? null) !== $credencial->conta_id || ($dados['t'] ?? null) !== $credencial->tipo) {
            throw new SegredoIndisponivel('Este segredo não pertence a esta clínica.');
        }

        return base64_decode($dados['s']);
    }

    private static function criarChave(): CofreChave
    {
        $par = sodium_crypto_box_keypair();

        return CofreChave::create([
            'publica' => base64_encode(sodium_crypto_box_publickey($par)),
            'privada_selada' => base64_encode(sodium_crypto_box_seal(sodium_crypto_box_secretkey($par), self::publicaMestra())),
            'mestra' => hash('sha256', self::publicaMestra()),
        ]);
    }

    private static function publicaMestra(): string
    {
        $publica = base64_decode((string) config('cofre.publica'), true);

        if (! $publica || strlen($publica) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) {
            throw new SegredoIndisponivel('O cofre não está configurado. Fale com o suporte.');
        }

        return $publica;
    }

    private static function parMestre(): string
    {
        $arquivo = (string) config('cofre.privada_arquivo');
        $privada = is_file($arquivo) ? base64_decode(trim((string) file_get_contents($arquivo)), true) : false;

        if (! $privada || strlen($privada) !== SODIUM_CRYPTO_BOX_SECRETKEYBYTES) {
            throw new SegredoIndisponivel('Este processo não tem a chave do cofre.');
        }

        return sodium_crypto_box_keypair_from_secretkey_and_publickey($privada, sodium_crypto_box_publickey_from_secretkey($privada));
    }
}
