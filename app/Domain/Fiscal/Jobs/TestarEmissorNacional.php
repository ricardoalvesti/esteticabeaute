<?php

namespace App\Domain\Fiscal\Jobs;

use App\Domain\Cofre\SegredoIndisponivel;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\Models\Conta;
use App\Domain\Fiscal\Canais\Nacional\Nacional;
use App\Domain\Fiscal\Canais\Nacional\SefinClient;
use App\Domain\Fiscal\Canais\Nacional\Xml;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Domain\Fiscal\NotaInvalida;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Confere se o certificado abre e se o governo responde. Só o worker abre o cofre; a tela lê o resultado. */
class TestarEmissorNacional implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $contaId) {}

    public static function chave(int $contaId): string
    {
        return "nfse-teste:{$contaId}";
    }

    public function handle(): void
    {
        app(ContaAtual::class)->comoConta(Conta::findOrFail($this->contaId), function (): void {
            Cache::put(self::chave($this->contaId), $this->testar(), now()->addMinutes(10));
        });
    }

    private function testar(): string
    {
        $config = ConfiguracaoFiscal::atual();
        $municipio = Xml::numeros($config->codigo_ibge);

        if (strlen($municipio) !== 7) {
            return 'Informe o código IBGE da cidade e salve a configuração.';
        }

        try {
            $resposta = (new SefinClient($config->ambiente, Nacional::chaves()))->convenio($municipio);
        } catch (NotaInvalida|SegredoIndisponivel $e) {
            return $e->getMessage();
        } catch (Throwable $e) {
            Log::warning('Teste do Emissor Nacional sem resposta.', ['erro' => $e::class]);

            return 'O Emissor Nacional não respondeu. Tente de novo em alguns minutos.';
        }

        return match (true) {
            $resposta->successful() => 'O governo aceitou o certificado e respondeu sobre o seu município.',
            $resposta->status() === 404 => 'O certificado passou, mas o município não aparece como conveniado ao Emissor Nacional.',
            in_array($resposta->status(), [401, 403, 495, 496], true) => 'O governo recusou o certificado digital. Confira se ele é da clínica e está válido.',
            default => 'O Emissor Nacional não respondeu. Tente de novo em alguns minutos.',
        };
    }
}
