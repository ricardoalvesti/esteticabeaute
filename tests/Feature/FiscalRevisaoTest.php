<?php

use App\Domain\Cofre\Cofre;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\Models\Venda;
use App\Domain\Fiscal\Canais\Simulado;
use App\Domain\Fiscal\Certificado;
use App\Domain\Fiscal\Jobs\ConsultarNota;
use App\Domain\Fiscal\Jobs\EmitirNota;
use App\Domain\Fiscal\Models\NotaEvento;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Fiscal\NotaInvalida;
use App\Domain\Fiscal\PendenciasFiscais;
use App\Domain\Fiscal\RespostaFiscal;
use App\Domain\Fiscal\SituacaoNota;
use App\Domain\Fiscal\TipoNota;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Pages\ConfiguracaoFiscal;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;

require_once __DIR__.'/../CofreSupport.php';
require_once __DIR__.'/../FiscalSupport.php';

beforeEach(function () {
    cofreDeTeste();
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->actingAs($this->user);
});

it('trocada a chave mestra, enviar de novo recupera o cofre', function () {
    $antiga = Cofre::guardar(Credencial::CERTIFICADO, 'velho', $this->user);
    cofreDeTeste(); // chave perdida: par novo
    $nova = Cofre::guardar(Credencial::CSC, 'novo', $this->user);

    expect(Cofre::abrir($nova))->toBe('novo')->and($antiga->fresh()->revogada_em)->not->toBeNull();
});

it('o worker confere se a chave privada combina com a pública', function () {
    $this->artisan('es:cofre:conferir')->assertOk();
    config(['cofre.publica' => base64_encode(sodium_crypto_box_publickey(sodium_crypto_box_keypair()))]);
    $this->artisan('es:cofre:conferir')->assertFailed();
});

it('senha errada fecha a janela e não deixa o certificado no disco', function () {
    Livewire::test(ConfiguracaoFiscal::class)
        ->callAction('certificado', ['arquivo' => UploadedFile::fake()->createWithContent('c.pfx', 'lixo'), 'senha' => 'x'])
        ->assertActionNotMounted();

    expect(FileUploadConfiguration::storage()->allFiles(FileUploadConfiguration::path()))->each->toEndWith('.json')
        ->and(Credencial::count())->toBe(0);
});

it('apaga envios abandonados depois de uma hora', function () {
    $disco = FileUploadConfiguration::storage(); // nos testes o Livewire usa um disco próprio
    $arquivo = FileUploadConfiguration::path('abandonado.pfx');
    $disco->put($arquivo, 'x');
    $this->artisan('es:envios:limpar')->assertOk();
    $disco->assertExists($arquivo);

    $this->travel(2)->hours();
    $this->artisan('es:envios:limpar')->assertOk();
    $disco->assertMissing($arquivo);
});

it('resposta atrasada da consulta não reenvia o que já foi reenviado', function () {
    configurarFiscal();
    $falso = new class extends Simulado
    {
        public int $envios = 0;

        public function emitir(NotaFiscal $nota): RespostaFiscal
        {
            $this->envios++;
            throw new RuntimeException('caiu');
        }

        public function consultar(NotaFiscal $nota): RespostaFiscal
        {
            // Enquanto esta consulta esperava, outra reenviou a nota.
            NotaFiscal::whereKey($nota->id)->update(['enviada_em' => now()->addMinute()]);

            return new RespostaFiscal(SituacaoNota::Pendente);
        }
    };
    app()->instance(Simulado::class, $falso);
    $nota = emitir($this->user, venderMisto($this->user));
    NotaFluxo::conferir($nota->id);

    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Enviando)->and($falso->envios)->toBe(1)
        ->and(new EmitirNota(1, 2))->toBeInstanceOf(ShouldBeUnique::class)
        ->and((new ConsultarNota(1, 2))->uniqueId())->not->toBe((new EmitirNota(1, 2))->uniqueId());

    NotaFluxo::conferir($nota->id);
    NotaFluxo::conferir($nota->id);
    expect(NotaEvento::where('tipo', 'sem_resposta')->count())->toBe(1);
});

it('item de valor zero não trava a nota', function () {
    configurarFiscal();
    $ok = Procedimento::create(['nome' => 'Com código', 'preco' => '100.00', 'codigo_servico' => '06.02.01']);
    $gratis = Procedimento::create(['nome' => 'Cortesia', 'preco' => '0.00']);
    $venda = vender($this->user, 10000, ['itens' => [
        ['tipo' => 'procedimento', 'id' => $ok->id, 'quantidade' => 1, 'preco' => 10000, 'profissional_id' => null],
        ['tipo' => 'procedimento', 'id' => $gratis->id, 'quantidade' => 1, 'preco' => 0, 'profissional_id' => null],
    ]]);

    expect(PendenciasFiscais::da($venda->load(['itens', 'paciente']), TipoNota::Nfse))->toBe([]);
});

it('a nota guarda os dados de quem emitiu', function () {
    $config = configurarFiscal();
    $nota = emitir($this->user, venderMisto($this->user));
    $config->update(['razao_social' => 'Outro Nome']);

    expect($nota->fresh()->emitente['razao_social'])->toBe('Clínica Fictícia Ltda');
});

it('sem conseguir gravar o XML a nota não vira autorizada', function () {
    configurarFiscal();
    $disco = Mockery::mock(FilesystemAdapter::class);
    $disco->shouldReceive('put')->andReturnFalse();
    Storage::set('docs', $disco);

    expect(fn () => emitir($this->user, venderMisto($this->user)))->toThrow(RuntimeException::class);
    expect(NotaFiscal::sole()->situacao)->toBe(SituacaoNota::Enviando);
});

it('arquivo que não é certificado dá mensagem, e quem guardou segredo não é excluído', function () {
    expect(fn () => Certificado::ler('lixo', 'x'))->toThrow(NotaInvalida::class);

    $outro = criarUsuario($this->conta);
    Cofre::guardar(Credencial::CSC, 'x', $outro);
    expect(Venda::temRegistroDe($outro))->toBeTrue();
});
