<?php

use App\Domain\Exames\Models\Exame;
use App\Domain\Exames\Models\ResultadoExame;
use App\Domain\Exames\Models\SolicitacaoExame;
use App\Domain\Pacientes\Models\Paciente;
use App\Support\Fuso;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Support.php';

it('carrega as sugestões de exames sem duplicar', function () {
    $conta = criarConta();

    $primeira = comoConta($conta, fn () => Exame::carregarSugestoes());
    $segunda = comoConta($conta, fn () => Exame::carregarSugestoes());

    expect($primeira)->toBe(count(Exame::SUGESTOES))->and($segunda)->toBe(0);
});

it('cada clínica tem o seu catálogo', function () {
    $a = criarConta('A');
    $b = criarConta('B');
    comoConta($a, fn () => Exame::create(['nome' => 'Hemograma']));

    expect(comoConta($b, fn () => Exame::count()))->toBe(0);
});

it('carrega as telas de exames', function (string $url) {
    $this->actingAs(criarUsuario(criarConta()))->get($url)->assertOk();
})->with([
    '/exames', '/exames/novo',
    '/solicitacoes-de-exames', '/solicitacoes-de-exames/novo',
    '/resultados-de-exames', '/resultados-de-exames/novo',
]);

function solicitacaoPronta($conta): SolicitacaoExame
{
    return comoConta($conta, function () {
        $p = Paciente::create(['nome' => 'Marina Teste']);
        $s = SolicitacaoExame::create(['paciente_id' => $p->id, 'solicitada_em' => Fuso::hoje()]);
        $s->exames()->attach(Exame::create(['nome' => 'Vitamina D (25-OH)', 'categoria' => 'Vitaminas', 'preparo' => 'Sem preparo'])->id);

        return $s;
    });
}

it('gera o PDF da solicitação pelo Gotenberg', function () {
    Http::fake(['*' => Http::response('%PDF-1.4 fake', 200)]);
    $conta = criarConta();
    $s = solicitacaoPronta($conta);

    $this->actingAs(criarUsuario($conta))->get("/solicitacoes-de-exames/{$s->id}/pdf")
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    Http::assertSent(fn ($req) => str_contains($req->url(), '/forms/chromium/convert/html'));
});

it('não deixa outra clínica abrir a solicitação', function () {
    Http::fake(['*' => Http::response('%PDF', 200)]);
    $s = solicitacaoPronta(criarConta('Dona'));

    $this->actingAs(criarUsuario(criarConta('Outra')))->get("/solicitacoes-de-exames/{$s->id}/pdf")->assertNotFound();
});

it('exige login para PDF e arquivos', function () {
    $this->get('/solicitacoes-de-exames/1/pdf')->assertRedirect('/login');
    $this->get('/resultados-de-exames/1/arquivo')->assertRedirect('/login');
});

it('entrega o arquivo do resultado só para a clínica dona', function () {
    Storage::fake('docs');
    Storage::disk('docs')->put('resultados/x/exame.pdf', 'conteudo');
    $dona = criarConta('Dona');

    $r = comoConta($dona, function () {
        $p = Paciente::create(['nome' => 'Paciente']);

        return ResultadoExame::create(['paciente_id' => $p->id, 'arquivo' => 'resultados/x/exame.pdf', 'nome_original' => 'exame.pdf']);
    });

    $this->actingAs(criarUsuario($dona))->get("/resultados-de-exames/{$r->id}/arquivo")->assertOk();
    $this->actingAs(criarUsuario(criarConta('Outra')))->get("/resultados-de-exames/{$r->id}/arquivo")->assertNotFound();
});
