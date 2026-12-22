<?php

use App\Domain\Cofre\Cofre;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Fiscal\MontaNota;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Fiscal\NotaInvalida;
use App\Domain\Fiscal\PendenciasFiscais;
use App\Domain\Fiscal\SituacaoNota;
use App\Domain\Fiscal\TipoNota;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Pages\ConfiguracaoFiscal as Pagina;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

require_once __DIR__.'/../FiscalSupport.php';
require_once __DIR__.'/../CofreSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    Queue::fake();
    Http::preventStrayRequests();
    cofreDeTeste();
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
    configurarNacional();
    certificado($this);
});

function certificado(object $teste, bool $comCadeia = false): void
{
    Cofre::guardar(Credencial::CERTIFICADO, json_encode(['pfx' => base64_encode(pfxDeTeste(comCadeia: $comCadeia)), 'senha' => 'segredo']), $teste->user, 'CLINICA', now()->addYear());
}

/** Troca o governo de mentira: cada chamada vale a partir de agora. */
function outroGoverno(Closure $responde): void
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake($responde);
}

function nfseDe(string $dps, string $chave): array
{
    $dps = preg_replace('/^<\?xml[^>]*>\s*/', '', $dps);
    $xml = '<?xml version="1.0" encoding="UTF-8"?><NFSe xmlns="http://www.sped.fazenda.gov.br/nfse" versao="1.02"><infNFSe><nNFSe>321</nNFSe>'.$dps.'</infNFSe></NFSe>';

    return ['chaveAcesso' => $chave, 'nfseXmlGZipB64' => base64_encode(gzencode($xml))];
}

function xmlDe(Request $pedido): string
{
    return gzdecode(base64_decode($pedido['dpsXmlGZipB64']));
}

const CHAVE_R = '23044002111222333000181000000000000126120000000012';

/** Envio sem resposta seguido de consulta que não encontra: a nota fica "incerta". */
function incerta(object $teste): NotaFiscal
{
    outroGoverno(fn (Request $p) => Http::response('', $p->method() === 'HEAD' ? 404 : 504));
    $nota = NotaFluxo::emitir(venderMisto($teste->user), TipoNota::Nfse, '', $teste->user);
    NotaFluxo::processar($nota->id);
    NotaFluxo::conferir($nota->id);

    return $nota->fresh();
}

it('C1: certificado com cadeia assina só com o da clínica', function () {
    certificado($this, comCadeia: true);
    $enviada = null;
    outroGoverno(function (Request $p) use (&$enviada) {
        $enviada = xmlDe($p);

        return Http::response(nfseDe($enviada, CHAVE_R), 201);
    });
    $nota = NotaFluxo::emitir(venderMisto($this->user), TipoNota::Nfse, '', $this->user);
    NotaFluxo::processar($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Autorizada);
    preg_match('/<X509Certificate>([^<]+)</', $enviada, $achado);
    $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split($achado[1], 64, "\n")."-----END CERTIFICATE-----\n";
    expect(openssl_x509_parse($pem)['subject']['CN'])->toBe('CLINICA FICTICIA:11222333000181');
});

it('C2: depois de um envio sem resposta, nada vira "rejeitada" sem certeza', function (string $caso) {
    $nota = incerta($this);
    expect($nota->situacao)->toBe(SituacaoNota::Pendente)->and($nota->envio_incerto)->toBeTrue();

    if ($caso === 'certificado revogado') {
        Credencial::query()->update(['revogada_em' => now()]);
    }

    outroGoverno(fn (Request $p) => match (true) {
        $p->method() === 'HEAD' => Http::response('', 404),
        $caso === 'dps já utilizada' => Http::response(['erros' => [['Codigo' => 'E0014', 'Descricao' => 'Já existe.']]], 400),
        default => Http::response('', 403),
    });
    NotaFluxo::processar($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Enviando);
})->with(['dps já utilizada', 'certificado recusado', 'certificado revogado']);

it('C2: não deixa cancelar aqui uma nota que pode estar no governo', function () {
    $nota = incerta($this);

    expect(fn () => NotaFluxo::cancelar($nota, $this->user, 'Quero cancelar esta nota'))->toThrow(NotaInvalida::class)
        ->and($nota->fresh()->situacao)->toBe(SituacaoNota::Pendente);
});

it('C2: uma recusa de conteúdo, sem nota no governo, encerra a dúvida', function () {
    $nota = incerta($this);
    outroGoverno(fn (Request $p) => $p->method() === 'HEAD' ? Http::response('', 404)
        : Http::response(['erros' => [['Codigo' => 'E0316', 'Descricao' => 'NBS inexistente.']]], 400));
    NotaFluxo::processar($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Rejeitada)->and($nota->fresh()->envio_incerto)->toBeFalse();
});

it('I1: resposta vazia na consulta do evento não vira cancelada', function (array $corpo, SituacaoNota $esperado) {
    outroGoverno(fn (Request $p) => Http::response(nfseDe(xmlDe($p), CHAVE_R), 201));
    $nota = NotaFluxo::emitir(venderMisto($this->user), TipoNota::Nfse, '', $this->user);
    NotaFluxo::processar($nota->id);
    NotaFluxo::cancelar($nota->fresh(), $this->user, 'Serviço não foi prestado', '2');
    outroGoverno(fn (Request $p) => $p->method() === 'GET' ? Http::response($corpo)
        : Http::response(['erros' => [['Codigo' => 'E0822', 'Descricao' => 'Prazo expirado.']]], 400));
    NotaFluxo::processarCancelamento($nota->id);

    expect($nota->fresh()->situacao)->toBe($esperado);
})->with([
    'lista vazia' => [[], SituacaoNota::Autorizada],
    'evento de verdade' => [fn () => ['eventos' => [['eventoXmlGZipB64' => base64_encode(gzencode('<evento><chNFSe>'.CHAVE_R.'</chNFSe><e101101/></evento>'))]]], SituacaoNota::Cancelada],
]);

it('I2: nota igual em valor, de outro envio, não é adotada', function () {
    $dela = null;
    outroGoverno(function (Request $p) use (&$dela) {
        if ($p->method() === 'POST') {
            $dela = preg_replace('/<cIntContrib>[^<]+</', '<cIntContrib>outroenvio<', xmlDe($p));

            return Http::response(['erros' => [['Codigo' => 'E0014', 'Descricao' => 'Já existe.']]], 400);
        }

        return match (true) {
            $p->method() === 'HEAD' => Http::response('', 200),
            str_contains($p->url(), '/dps/') => Http::response(['chaveAcesso' => CHAVE_R]),
            default => Http::response(nfseDe($dela, CHAVE_R)),
        };
    });
    $nota = NotaFluxo::emitir(venderMisto($this->user), TipoNota::Nfse, '', $this->user);
    NotaFluxo::processar($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Rejeitada)->and($nota->fresh()->chave_acesso)->toBeNull();
});

it('I3: a numeração continua de onde as notas antigas pararam', function () {
    config(['nfse.producao' => true]);
    ConfiguracaoFiscal::atual()->update(['ambiente' => 'producao']);
    $antiga = NotaFluxo::emitir(venderMisto($this->user), TipoNota::Nfse, '', $this->user);
    $antiga->update(['numero' => 9]);
    DB::table('series_fiscais')->update(['proximo_numero' => 1]); // como deixaria a migração sobre dados antigos

    expect(NotaFluxo::emitir(venderMisto($this->user), TipoNota::Nfse, '', $this->user)->numero)->toBe(10);
});

it('I4: a série não passa do que o banco guarda', function () {
    Filament::setCurrentPanel('clinica');
    $this->actingAs($this->user);

    Livewire::test(Pagina::class)->fillForm(['serie_nfse' => 40000])->call('salvar')->assertHasFormErrors(['serie_nfse']);
});

it('M1: trocar de canal não faz duas notas brigarem pelo mesmo grupo', function () {
    Queue::fake();
    $venda = venderMisto($this->user);
    $proc = Procedimento::create(['nome' => 'Extra '.Str::random(5), 'preco' => '10.00', 'codigo_servico' => '04.08.01']);
    $venda->itens()->create($venda->itens->first()->only(['tipo', 'quantidade', 'preco_unitario', 'custo_unitario', 'total', 'descricao'])
        + ['procedimento_id' => $proc->id]);
    $venda = $venda->fresh(['itens', 'paciente']);
    $pedidos = MontaNota::aEmitir($venda);
    $primeira = NotaFluxo::emitir($venda, TipoNota::Nfse, '', $this->user, $pedidos[0]['grupo']);
    ConfiguracaoFiscal::atual()->update(['canal_nfse' => 'simulado']);
    NotaFluxo::emitir($venda, TipoNota::Nfse, '', $this->user);
    $primeira->update(['situacao' => SituacaoNota::Cancelada]);

    expect(NotaFluxo::emitir($venda, TipoNota::Nfse, '', $this->user)->situacao)->toBe(SituacaoNota::Pendente)
        ->and(NotaFiscal::where('situacao', '!=', SituacaoNota::Cancelada)->count())->toBe(2);
});

it('M2: pendência de um item não trava a nota dos outros', function () {
    $venda = venderMisto($this->user);
    $outro = Procedimento::create(['nome' => 'Sem código '.Str::random(5), 'preco' => '10.00']);
    $item = $venda->itens()->create($venda->itens->first()->only(['tipo', 'quantidade', 'preco_unitario', 'custo_unitario', 'total', 'descricao'])
        + ['procedimento_id' => $outro->id]);
    $venda = $venda->fresh(['itens', 'paciente']);

    expect(PendenciasFiscais::da($venda, TipoNota::Nfse))->not->toBe([])
        ->and(PendenciasFiscais::da($venda, TipoNota::Nfse, [$venda->itens->first()->id]))->toBe([]);
});

it('M3: erro nosso antes do envio aparece para o usuário', function () {
    ConfiguracaoFiscal::atual()->update(['codigo_ibge' => '2304400']);
    $nota = NotaFluxo::emitir(venderMisto($this->user), TipoNota::Nfse, '', $this->user);
    DB::table('notas_fiscais')->where('id', $nota->id)->update(['itens' => '[]']);
    outroGoverno(fn () => Http::response('', 500));
    NotaFluxo::processar($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Rejeitada);
    Http::assertNothingSent();
});

it('M4: o resumo mostra o número da NFS-e do governo', function () {
    $nota = notaNacional(nota: ['emitida_em' => now(), 'situacao' => 'autorizada', 'protocolo' => '321']);
    $nota->emitente = $nota->emitente + ['razao_social' => 'Clínica Fictícia'];

    expect(view('pdf.nota', ['nota' => $nota])->render())->toContain('NFS-e) nº 321')->toContain('DPS 7');
});
