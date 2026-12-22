<?php

use App\Domain\Cofre\Cofre;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fiscal\Canais\Nacional\PedidoCancelamento;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Fiscal\SituacaoNota;
use App\Domain\Fiscal\TipoNota;
use App\Filament\Clinica\Pages\ConfiguracaoFiscal;
use App\Filament\Clinica\Resources\Fiscal\Pages\ListNotasFiscais;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../FiscalSupport.php';
require_once __DIR__.'/../CofreSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    Http::preventStrayRequests();
    cofreDeTeste();
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
    Filament::setCurrentPanel('clinica');
    $this->actingAs($this->user);
});

function comCertificado(object $teste): void
{
    Cofre::guardar(Credencial::CERTIFICADO, json_encode(['pfx' => base64_encode(pfxDeTeste()), 'senha' => 'segredo']), $teste->user, 'CLINICA', now()->addYear());
}

it('testa a conexão e diz o que o governo respondeu', function (int $status, string $esperado) {
    configurarNacional();
    comCertificado($this);
    Http::fake(['*/parametros_municipais/2304400/convenio' => Http::response([], $status)]);

    Livewire::test(ConfiguracaoFiscal::class)->callAction('testarConexao')->assertSee($esperado);
})->with([
    [200, 'aceitou o certificado'],
    [404, 'não aparece como conveniado'],
    [403, 'recusou o certificado'],
    [500, 'não respondeu'],
]);

it('o teste de conexão sem certificado diz o que falta, e só aparece no canal do governo', function () {
    configurarNacional();
    Livewire::test(ConfiguracaoFiscal::class)->callAction('testarConexao')->assertSee('Envie o certificado digital');

    App\Domain\Fiscal\Models\ConfiguracaoFiscal::atual()->update(['canal_nfse' => 'simulado']);
    Livewire::test(ConfiguracaoFiscal::class)->assertActionHidden('testarConexao')->assertDontSee('Testar conexão com o governo');
});

it('no cancelamento pelo governo pede o tipo de motivo', function () {
    Queue::fake();
    configurarNacional();
    comCertificado($this);
    $nota = NotaFluxo::emitir(venderMisto($this->user), TipoNota::Nfse, '', $this->user);
    $nota->update(['situacao' => SituacaoNota::Autorizada, 'chave_acesso' => str_repeat('1', 50), 'emitida_em' => now()]);

    Livewire::test(ListNotasFiscais::class)
        ->callTableAction('cancelar', $nota, ['codigo' => '1', 'motivo' => 'Valor digitado errado'])
        ->assertHasNoTableActionErrors();

    expect($nota->fresh()->codigo_cancelamento)->toBe('1')->and($nota->fresh()->motivo_cancelamento)->toBe('Valor digitado errado')
        ->and(PedidoCancelamento::xml($nota->fresh(), now()))->toContain('<cMotivo>1</cMotivo>');
});

it('o resumo diz se a nota vale ou não', function (string $canal, string $ambiente, array $contem, array $naoContem) {
    $nota = notaNacional(nota: ['canal' => $canal, 'ambiente' => $ambiente, 'emitida_em' => now(), 'situacao' => 'autorizada', 'chave_acesso' => str_repeat('1', 50)]);
    $nota->emitente = $nota->emitente + ['razao_social' => 'Clínica Fictícia'];
    $html = view('pdf.nota', ['nota' => $nota])->render();

    expect($html)->toContain(...$contem);
    foreach ($naoContem as $texto) {
        expect($html)->not->toContain($texto);
    }
})->with([
    'simulada' => ['simulado', 'homologacao', ['SEM VALOR FISCAL'], ['ConsultaPublica']],
    'testes do governo' => ['nacional', 'homologacao', ['SEM VALOR FISCAL', 'ambiente de testes'], []],
    'produção' => ['nacional', 'producao', ['não substitui o DANFSe', 'ConsultaPublica'], ['SEM VALOR FISCAL']],
]);
