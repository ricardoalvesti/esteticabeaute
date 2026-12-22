<?php

use App\Domain\Cofre\Cofre;
use App\Domain\Cofre\Models\Credencial;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fiscal\Certificado;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal;
use App\Domain\Fiscal\PendenciasFiscais;
use App\Domain\Fiscal\TipoNota;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Filament\Clinica\Pages\ConfiguracaoFiscal as Pagina;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;

require_once __DIR__.'/../FiscalSupport.php';
require_once __DIR__.'/../CofreSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    FileUploadConfiguration::storage();
    cofreDeTeste();
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
});

it('o regime da clínica vira a opção do Simples da DPS', function (string $regime, ?string $apuracao, array $esperado) {
    $config = new ConfiguracaoFiscal(['regime' => $regime, 'apuracao_sn' => $apuracao]);

    expect([$config->opSimpNac(), $config->regApTribSN()])->toBe($esperado);
})->with([
    ['mei', null, [2, null]],
    ['simples', null, [3, 1]],
    ['simples', '3', [3, 3]],
    ['simples_excesso', null, [3, 2]],
    ['normal', '1', [1, null]],
]);

it('lê o CNPJ do certificado', function () {
    expect(Certificado::ler(pfxDeTeste(), 'segredo')['cnpj'])->toBe('11222333000181');
});

it('recusa certificado de outro CNPJ, mas aceita filial', function () {
    configurarFiscal();
    Filament::setCurrentPanel('clinica');
    $this->actingAs($this->user);
    $enviar = fn (string $cnpj) => Livewire::test(Pagina::class)->callAction('certificado', [
        'arquivo' => UploadedFile::fake()->createWithContent('c.pfx', pfxDeTeste($cnpj)), 'senha' => 'segredo',
    ]);

    $enviar('99888777000166')->assertNotified('Este certificado é de outro CNPJ. Envie o da clínica.');
    expect(Credencial::ativa(Credencial::CERTIFICADO))->toBeNull();

    $enviar('11222333000262')->assertNotified('Certificado guardado');
});

it('no canal do governo exige códigos completos e certificado', function () {
    configurarNacional();
    $this->travelTo('2026-06-10 12:00');
    $proc = Procedimento::create(['nome' => 'Limpeza', 'preco' => '100.00', 'codigo_servico' => '6.02']);
    $venda = vender($this->user, 10000, ['itens' => [['tipo' => 'procedimento', 'id' => $proc->id, 'quantidade' => 1, 'preco' => 10000, 'profissional_id' => null]]]);
    $textos = fn () => implode(' ', array_column(PendenciasFiscais::da($venda, TipoNota::Nfse), 'texto'));

    expect($textos())->toContain('6 números')->toContain('certificado')->not->toContain('IBS/CBS');

    $proc->update(['codigo_servico' => '06.02.01']);
    Cofre::guardar(Credencial::CERTIFICADO, '{}', $this->user, 'CLINICA', now()->addYear());
    expect($textos())->toBe('');

    $venda->update(['data' => '2027-01-02']);
    expect($textos())->toContain('NBS')->toContain('IBS/CBS')->toContain('indicador da operação');

    $proc->update(['nbs' => '1.2602.30.00', 'cst_ibs_cbs' => '000', 'classificacao_ibs_cbs' => '000001', 'ind_operacao' => '030101']);
    expect($textos())->toBe('');
});

it('pede o percentual do Simples só para ME/EPP', function () {
    configurarNacional(['percentual_tributos_sn' => null]);
    $venda = venderMisto($this->user);
    $textos = implode(' ', array_column(PendenciasFiscais::da($venda, TipoNota::Nfse), 'texto'));

    expect($textos)->toContain('percentual de tributos do Simples');
});

it('não muda nada no canal simulado', function () {
    configurarFiscal();
    $venda = venderMisto($this->user);

    expect(PendenciasFiscais::da($venda, TipoNota::Nfse))->toBe([]);
});
