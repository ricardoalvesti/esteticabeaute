<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Cofre\Cofre;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal as Dados;
use App\Filament\Clinica\Pages\ConfiguracaoFiscal;
use App\Filament\Clinica\Resources\Produtos\Pages\CreateProduto;
use App\Rules\CnpjValido;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

require_once __DIR__.'/../Support.php';
require_once __DIR__.'/../CofreSupport.php';

beforeEach(function () {
    cofreDeTeste();
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->actingAs($this->user);
});

it('valida o CNPJ, inclusive o alfanumérico', function () {
    expect(CnpjValido::valido('11.222.333/0001-81'))->toBeTrue()
        ->and(CnpjValido::valido('12.ABC.345/01DE-35'))->toBeTrue()
        ->and(CnpjValido::valido('11.222.333/0001-82'))->toBeFalse()
        ->and(CnpjValido::valido('00000000000000'))->toBeFalse();
});

it('salva a configuração e recusa CNPJ errado', function () {
    Livewire::test(ConfiguracaoFiscal::class)->fillForm(['cnpj' => '11.222.333/0001-82'])->call('salvar')->assertHasFormErrors(['cnpj']);
    Livewire::test(ConfiguracaoFiscal::class)->fillForm(['cnpj' => '11.222.333/0001-81', 'razao_social' => 'Clínica Fictícia', 'uf' => 'ce'])
        ->call('salvar')->assertHasNoFormErrors();

    expect(Dados::sole())->uf->toBe('CE')->conta_id->toBe($this->conta->id);
});

it('guarda o certificado e avisa senha errada', function () {
    $chave = openssl_pkey_new(['private_key_bits' => 2048]);
    $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'CLINICA FICTICIA'], $chave), null, $chave, 365);
    openssl_pkcs12_export($cert, $pfx, $chave, 'segredo');

    Livewire::test(ConfiguracaoFiscal::class)->callAction('certificado', ['arquivo' => UploadedFile::fake()->createWithContent('c.pfx', $pfx), 'senha' => 'errada'])
        ->assertNotified('Não foi possível abrir o certificado. Confira o arquivo (.pfx) e a senha.');
    expect(Credencial::count())->toBe(0);

    Livewire::test(ConfiguracaoFiscal::class)->callAction('certificado', ['arquivo' => UploadedFile::fake()->createWithContent('c.pfx', $pfx), 'senha' => 'segredo'])
        ->assertNotified('Certificado guardado')->assertSee('CLINICA FICTICIA');

    $c = Credencial::ativa(Credencial::CERTIFICADO);
    expect($c->titular)->toBe('CLINICA FICTICIA')->and(json_decode(Cofre::abrir($c), true)['senha'])->toBe('segredo');
});

it('só o administrador entra e vê os dados fiscais', function () {
    $recepcao = criarUsuario($this->conta, PapelUsuario::Recepcao);
    $this->actingAs($recepcao);

    expect(ConfiguracaoFiscal::canAccess())->toBeFalse();
    Livewire::test(CreateProduto::class)->assertDontSee('Dados fiscais');
    $this->actingAs($this->user);
    Livewire::test(CreateProduto::class)->assertSee('Dados fiscais');
});
