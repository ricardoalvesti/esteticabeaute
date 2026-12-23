<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Fiscal\Models\ConfiguracaoFiscal as Dados;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Pages\ConfiguracaoFiscal;
use App\Filament\Clinica\Resources\Pacientes\Pages\EditPaciente;
use App\Support\BuscaCep;
use Filament\Facades\Filament;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

require_once __DIR__.'/../FiscalSupport.php';

beforeEach(function () {
    Http::preventStrayRequests();
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
    Filament::setCurrentPanel('clinica');
    $this->actingAs($this->user);
});

function cepDaSe(array $dados = []): array
{
    return $dados + ['cep' => '01001-000', 'logradouro' => 'Praça da Sé', 'complemento' => 'lado ímpar', 'bairro' => 'Sé',
        'localidade' => 'São Paulo', 'uf' => 'SP', 'ibge' => '3550308'];
}

it('o CEP preenche o endereço na configuração fiscal e no paciente', function () {
    Http::fake(['viacep.com.br/*' => Http::response(cepDaSe())]);
    $paciente = Paciente::create(['nome' => 'Marina Fictícia', 'telefone' => '(85) 98811-2233']);
    $esperado = ['logradouro' => 'Praça da Sé', 'bairro' => 'Sé', 'municipio' => 'São Paulo', 'uf' => 'SP', 'codigo_ibge' => '3550308', 'numero' => '10', 'complemento' => null];

    Livewire::test(ConfiguracaoFiscal::class)->set('data.numero', '10')->set('data.cep', '01001-000')->assertSchemaStateSet($esperado);
    Livewire::test(EditPaciente::class, ['record' => $paciente->id])->set('data.numero', '10')->set('data.cep', '01001-000')->assertSchemaStateSet($esperado);

    Http::assertSentCount(1); // a segunda veio do cache
    Http::assertSent(fn (Request $p) => $p->url() === 'https://viacep.com.br/ws/01001000/json/');
});

it('CEP incompleto não consulta', function () {
    Livewire::test(ConfiguracaoFiscal::class)->set('data.cep', '01001')->assertNotNotified();
    Http::assertNothingSent();
});

it('CEP inexistente ou serviço fora avisa e não apaga o que foi digitado', function (mixed $resposta, string $aviso) {
    Http::fake(['viacep.com.br/*' => $resposta]);

    Livewire::test(ConfiguracaoFiscal::class)->set('data.logradouro', 'Rua Minha')->set('data.cep', '99999-999')
        ->assertNotified($aviso)->assertSchemaStateSet(['logradouro' => 'Rua Minha']);
})->with([
    'inexistente' => [fn () => Http::response(['erro' => 'true']), 'CEP não encontrado'],
    'erro 500' => [fn () => Http::response('', 500), 'Não foi possível buscar o CEP agora'],
    'sem conexão' => [fn () => Http::failedConnection(), 'Não foi possível buscar o CEP agora'],
    'resposta estranha' => [fn () => Http::response('<html></html>'), 'Não foi possível buscar o CEP agora'],
]);

it('CEP único da cidade mantém a rua digitada, mas não a de outra cidade', function () {
    Http::fake(['viacep.com.br/*' => Http::response(cepDaSe(['logradouro' => '', 'bairro' => '', 'localidade' => 'Cidade Fictícia', 'uf' => 'CE', 'ibge' => '2300001']))]);

    Livewire::test(ConfiguracaoFiscal::class)->set('data.logradouro', 'Rua Minha')->set('data.cep', '62000-000')
        ->assertSchemaStateSet(['logradouro' => 'Rua Minha', 'municipio' => 'Cidade Fictícia']);

    Dados::atual()->fill(['logradouro' => 'Praça da Sé', 'codigo_ibge' => '3550308'])->save();
    Livewire::test(ConfiguracaoFiscal::class)->set('data.cep', '62000-000')->assertSchemaStateSet(['logradouro' => null, 'codigo_ibge' => '2300001']);
});

it('uma falha não fica guardada', function () {
    Http::fake(['viacep.com.br/*' => Http::sequence()->push('', 500)->push(cepDaSe())]);

    expect(fn () => BuscaCep::buscar('01001-000'))->toThrow(RuntimeException::class)
        ->and(BuscaCep::buscar('01001-000')['municipio'])->toBe('São Paulo');
});
