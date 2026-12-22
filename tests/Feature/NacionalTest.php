<?php

use App\Domain\Cofre\Cofre;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Fiscal\SituacaoNota;
use App\Domain\Fiscal\TipoNota;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../FiscalSupport.php';
require_once __DIR__.'/../CofreSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    Queue::fake();
    Http::preventStrayRequests();
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
    cofreDeTeste();
    configurarNacional();
    Cofre::guardar(Credencial::CERTIFICADO, json_encode(['pfx' => base64_encode(pfxDeTeste()), 'senha' => 'segredo']), $this->user, 'CLINICA', now()->addYear());
});

const CHAVE = '23044002111222333000181000000000000126120000000012';

/** Uma nota pronta na fila. */
function naFila(object $teste, array $dados = []): NotaFiscal
{
    return NotaFluxo::emitir(venderMisto($teste->user), TipoNota::Nfse, '', $teste->user);
}

function dpsEnviada(Request $pedido, string $campo = 'dpsXmlGZipB64'): string
{
    return gzdecode(base64_decode($pedido[$campo]));
}

function nfseCom(string $dps): array
{
    $dps = preg_replace('/^<\?xml[^>]*>\s*/', '', $dps);
    $xml = '<?xml version="1.0" encoding="UTF-8"?><NFSe xmlns="http://www.sped.fazenda.gov.br/nfse" versao="1.02"><infNFSe><nNFSe>321</nNFSe>'.$dps.'</infNFSe></NFSe>';

    return ['chaveAcesso' => CHAVE, 'nfseXmlGZipB64' => base64_encode(gzencode($xml))];
}

/**
 * Um governo de mentira.
 *
 * @param  array<string, mixed>  $respostas  "METODO trecho" => resposta, na ordem em que se procura
 */
function governo(array $respostas): void
{
    Http::fake(function (Request $pedido) use ($respostas) {
        foreach ($respostas as $chave => $resposta) {
            [$metodo, $trecho] = explode(' ', $chave);

            if ($pedido->method() === $metodo && str_contains($pedido->url(), $trecho)) {
                return $resposta instanceof Closure ? $resposta($pedido) : $resposta;
            }
        }

        return Http::response('', 404);
    });
}

function autoriza(): array
{
    return ['POST /nfse' => fn (Request $p) => Http::response(nfseCom(dpsEnviada($p)), 201)];
}

function recusa(string $codigo = 'E0160', string $texto = 'Opção do Simples não confere.'): mixed
{
    return Http::response(['erros' => [['Codigo' => $codigo, 'Descricao' => $texto]]], 400);
}

it('envia a DPS assinada ao ambiente de testes e guarda a nota autorizada', function () {
    governo(autoriza());
    $nota = naFila($this);
    NotaFluxo::processar($nota->id);
    $nota->refresh();

    expect($nota->situacao)->toBe(SituacaoNota::Autorizada)
        ->and($nota->chave_acesso)->toBe(CHAVE)
        ->and($nota->protocolo)->toBe('321')
        ->and(Storage::disk('docs')->get($nota->xml_path))->toContain('<nNFSe>321</nNFSe>');
    Http::assertSent(fn (Request $p) => $p->url() === 'https://sefin.producaorestrita.nfse.gov.br/SefinNacional/nfse'
        && str_contains(dpsEnviada($p), '<SignatureValue>') && str_contains(dpsEnviada($p), '<tpAmb>2</tpAmb>'));
});

it('com a produção liberada usa o endereço v2', function () {
    config(['nfse.producao' => true]);
    ConfiguracaoFiscal::atual()->update(['ambiente' => 'producao']);
    governo(autoriza());
    NotaFluxo::processar(naFila($this)->id);

    Http::assertSent(fn (Request $p) => $p->url() === 'https://sefin.nfse.gov.br/v2/nfse' && str_contains(dpsEnviada($p), '<tpAmb>1</tpAmb>'));
});

it('não fala com a produção se ela for bloqueada depois de a nota entrar na fila', function () {
    config(['nfse.producao' => true]);
    ConfiguracaoFiscal::atual()->update(['ambiente' => 'producao']);
    $nota = naFila($this);
    config(['nfse.producao' => false]);
    governo(autoriza());
    NotaFluxo::processar($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Rejeitada);
    Http::assertNothingSent();
});

it('mostra o código e o texto da rejeição, sem registrar dados no log', function () {
    Log::spy();
    governo(['POST /nfse' => recusa()]);
    $nota = naFila($this);
    NotaFluxo::processar($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Rejeitada)
        ->and($nota->fresh()->motivo)->toBe('E0160: Opção do Simples não confere.');
    Log::shouldNotHaveReceived('info');
    Log::shouldNotHaveReceived('debug');
    Log::shouldNotHaveReceived('error');
});

it('certificado recusado na conexão é rejeição, não espera', function () {
    governo(['POST /nfse' => Http::response('', 403)]);
    $nota = naFila($this);
    NotaFluxo::processar($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Rejeitada)->and($nota->fresh()->motivo)->toContain('certificado');
});

it('sem resposta fica aguardando e a consulta descobre que nunca chegou', function () {
    governo(['POST /nfse' => Http::response('', 503)]);
    $nota = naFila($this);
    NotaFluxo::processar($nota->id);
    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Enviando);

    NotaFluxo::conferir($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Pendente);
    Http::assertSent(fn (Request $p) => $p->method() === 'HEAD' && str_ends_with($p->url(), '/dps/DPS230440021122233300018100001000000000000001'));
});

it('sem resposta, mas gerada: a consulta traz a nota sem reenviar', function () {
    $enviada = null;
    governo([
        'POST /nfse' => function (Request $p) use (&$enviada) {
            $enviada = dpsEnviada($p);

            return Http::response('', 504);
        },
        'HEAD /dps/' => Http::response('', 200),
        'GET /dps/' => Http::response(['chaveAcesso' => CHAVE]),
        'GET /nfse/' => function () use (&$enviada) {
            return Http::response(nfseCom($enviada));
        },
    ]);
    $nota = naFila($this);
    NotaFluxo::processar($nota->id);
    NotaFluxo::conferir($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Autorizada)->and($nota->fresh()->chave_acesso)->toBe(CHAVE);
    Http::assertSentCount(4); // um envio e três consultas
});

it('número já usado por outra nota não é adotado', function () {
    $outra = null;
    governo([
        'POST /nfse' => function (Request $p) use (&$outra) {
            $outra = str_replace('<vServ>200.00</vServ>', '<vServ>999.00</vServ>', dpsEnviada($p));

            return recusa('E0014', 'DPS já utilizada.');
        },
        'HEAD /dps/' => Http::response('', 200),
        'GET /dps/' => Http::response(['chaveAcesso' => CHAVE]),
        'GET /nfse/' => function () use (&$outra) {
            return Http::response(nfseCom($outra));
        },
    ]);
    $nota = naFila($this);
    NotaFluxo::processar($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Rejeitada)->and($nota->fresh()->motivo)->toContain('série')
        ->and($nota->fresh()->chave_acesso)->toBeNull();
});

it('não envia sem certificado', function () {
    $nota = naFila($this);
    Credencial::query()->update(['revogada_em' => now()]);
    governo([]);
    NotaFluxo::processar($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Rejeitada)->and($nota->fresh()->motivo)->toContain('certificado');
    Http::assertNothingSent();
});

it('cancela, ou mostra por que o governo recusou', function (Closure|array $eventos, SituacaoNota $situacao, ?string $motivo) {
    governo(autoriza() + []);
    $nota = naFila($this);
    NotaFluxo::processar($nota->id);
    NotaFluxo::cancelar($nota->fresh(), $this->user, 'Serviço não foi prestado ao paciente', '2');
    Http::swap(new Factory);
    Http::preventStrayRequests();
    governo($eventos instanceof Closure ? $eventos() : $eventos);
    NotaFluxo::processarCancelamento($nota->id);

    expect($nota->fresh()->situacao)->toBe($situacao)->and($nota->fresh()->motivo)->toBe($motivo);
})->with([
    'aceito' => [fn () => ['POST /eventos' => fn (Request $p) => str_contains(dpsEnviada($p, 'pedidoRegistroEventoXmlGZipB64'), '<cMotivo>2</cMotivo>')
        ? Http::response(['eventoXmlGZipB64' => ''], 201) : recusa('X', 'motivo errado')], SituacaoNota::Cancelada, null],
    'recusado' => [fn () => ['POST /eventos' => recusa('E0822', 'Prazo expirado.')], SituacaoNota::Autorizada, 'E0822: Prazo expirado.'],
    'já registrado' => [fn () => ['POST /eventos' => recusa('E0840', 'Evento já existe.'), 'GET /eventos/101101' => Http::response(['eventoXmlGZipB64' => base64_encode(gzencode('<evento><chNFSe>'.CHAVE.'</chNFSe><e101101/></evento>'))])], SituacaoNota::Cancelada, null],
]);
