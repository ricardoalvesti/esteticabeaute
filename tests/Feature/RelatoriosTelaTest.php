<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Relatorios\Exportar\ArquivoPdf;
use App\Domain\Relatorios\Models\RelatorioBaixado;
use App\Domain\Relatorios\Relatorio;
use App\Filament\Clinica\Pages\Relatorios;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Attributes\Url;
use Livewire\Livewire;

require_once __DIR__.'/../RelatorioSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->actingAs($this->user);
    $this->ana = profissional($this->conta);
    /** Atendimentos iguais, gravados de uma vez. */
    $this->muitos = function (int $quantos) {
        $modelo = atendido($this->ana)->getRawOriginal();
        unset($modelo['id']);
        foreach (array_chunk(array_fill(0, $quantos - 1, $modelo), 500) as $lote) {
            DB::table('atendimentos')->insert($lote);
        }
    };
    $this->baixado = fn ($tela) => base64_decode($tela->effects['download']['content']);
});

it('abre em atendimentos deste mês, com os relatórios de cada papel', function (PapelUsuario $papel, array $ve, array $naoVe) {
    $this->actingAs(criarUsuario($this->conta, $papel));
    $this->get('/relatorios')->assertOk();
    $tela = Livewire::test(Relatorios::class)->assertSet('periodo', 'mes')->assertSeeHtml('<h1>Atendimentos realizados</h1>');

    foreach ($ve as $titulo) {
        $tela->assertSee($titulo);
    }
    foreach ($naoVe as $titulo) {
        $tela->assertDontSee($titulo);
    }
})->with([
    [PapelUsuario::Admin, ['Procedimentos mais feitos', 'Retornos a combinar', 'Atendidos e não cobrados', 'Quem está devendo', 'Produção por profissional', 'Faltas e cancelamentos', 'Pacientes que não voltaram', 'Aniversariantes do mês', 'Recebimentos', 'Pacotes com sessões a usar', 'Produtos e lotes aplicados'], []],
    [PapelUsuario::Recepcao, ['Retornos a combinar', 'Atendidos e não cobrados', 'Quem está devendo', 'Faltas e cancelamentos', 'Pacientes que não voltaram', 'Aniversariantes do mês', 'Pacotes com sessões a usar'], ['Procedimentos mais feitos', 'Produção por profissional', 'Recebimentos', 'Produtos e lotes aplicados']],
    [PapelUsuario::Profissional, ['Procedimentos mais feitos', 'Retornos a combinar', 'Faltas e cancelamentos', 'Produtos e lotes aplicados'], ['Atendidos e não cobrados', 'Quem está devendo', 'Produção por profissional', 'Pacientes que não voltaram', 'Aniversariantes do mês', 'Recebimentos', 'Pacotes com sessões a usar']],
]);

it('relatório inválido ou proibido cai no primeiro permitido, também ao baixar', function (string $r) {
    $this->actingAs(criarUsuario($this->conta, PapelUsuario::Recepcao));
    atendido($this->ana);

    $tela = Livewire::withQueryParams(['r' => $r])->test(Relatorios::class)->assertSeeHtml('<h1>Atendimentos realizados</h1>');
    $tela->set('r', $r)->call('baixar', 'csv')->assertFileDownloaded('atendimentos-2026-12-01-a-2026-12-31.csv');
    expect(RelatorioBaixado::sole()->relatorio)->toBe('atendimentos');
})->with(['producao', 'nada']);

it('o profissional não baixa o de outro nem adulterando o filtro', function () {
    $duda = profissional($this->conta);
    atendido($duda, dados: ['paciente_id' => Paciente::create(['nome' => 'Paciente Alheio'])->id]);
    atendido($this->ana);
    $this->actingAs($this->ana);

    $csv = ($this->baixado)(Livewire::test(Relatorios::class)->set('profissional', (string) $duda->id)->call('baixar', 'csv'));
    expect($csv)->toContain('Bia Fictícia')->not->toContain('Alheio');
});

it('formato desconhecido não baixa nem registra', function () {
    Livewire::test(Relatorios::class)->call('baixar', 'exe')->assertStatus(404);
    expect(RelatorioBaixado::count())->toBe(0);
});

it('atalhos de período', function (string $periodo, string $de, string $ate) {
    Livewire::test(Relatorios::class)->set('periodo', $periodo)->call('baixar', 'csv')->assertFileDownloaded("atendimentos-{$de}-a-{$ate}.csv");
})->with([
    ['hoje', '2026-12-21', '2026-12-21'], ['semana', '2026-12-15', '2026-12-21'], ['mes', '2026-12-01', '2026-12-31'],
    ['anterior', '2026-11-01', '2026-11-30'], ['inventado', '2026-12-01', '2026-12-31'],
]);

it('acerta datas invertidas, vazias, erradas e longas demais', function (string $de, string $ate, string $deEsperado, string $ateEsperado) {
    Livewire::test(Relatorios::class)->set('periodo', 'datas')->set('de', $de)->set('ate', $ate)
        ->call('baixar', 'csv')->assertFileDownloaded("atendimentos-{$deEsperado}-a-{$ateEsperado}.csv");
})->with([
    'invertidas' => ['2026-12-20', '2026-12-10', '2026-12-10', '2026-12-20'],
    'vazias' => ['', '', '2026-12-01', '2026-12-31'],
    'erradas' => ['abc', '2026-11-15', '2026-11-01', '2026-11-15'],
    'dia que não existe' => ['2026-02-31', '2026-02-28', '2026-02-01', '2026-02-28'],
    'um ano cheio' => ['2025-12-22', '2026-12-21', '2025-12-22', '2026-12-21'],
    'mais de um ano' => ['2020-01-01', '2026-12-21', '2025-12-22', '2026-12-21'],
]);

it('avisa quando corta o período', function () {
    Livewire::test(Relatorios::class)->set('periodo', 'datas')->set('de', '2020-01-01')->set('ate', '2026-12-21')->assertSee('no máximo 12 meses');
});

it('mostra 50 por página, com resumo e arquivo de tudo', function () {
    ($this->muitos)(60);
    $tela = Livewire::test(Relatorios::class)->assertSee('Página 1 de 2')->assertSeeHtml('<strong>60</strong>');
    expect(substr_count($tela->html(), 'data-linha'))->toBe(50);

    $tela->call('irPara', 2);
    expect(substr_count($tela->html(), 'data-linha'))->toBe(10);
    expect(substr_count(($this->baixado)($tela->call('baixar', 'csv')), 'Bia Fictícia'))->toBe(60);

    $tela->call('irPara', 99)->assertSee('Página 2 de 2')->set('busca', 'bia')->assertSee('Página 1 de 2');
});

it('trocar de relatório limpa a busca e mantém o período', function () {
    Livewire::test(Relatorios::class)->set('busca', 'bia')->set('periodo', 'anterior')->set('r', 'procedimentos')->assertSet('busca', '')->assertSet('periodo', 'anterior');
});

it('só o relatório escolhido vai para o endereço', function () {
    $comUrl = collect((new ReflectionClass(Relatorios::class))->getProperties())->filter(fn ($p) => $p->getDeclaringClass()->getName() === Relatorios::class && $p->getAttributes(Url::class) !== [])->map->getName()->values()->all();

    expect($comUrl)->toBe(['r']);
});

it('registra quem baixou, sem o texto da busca', function () {
    ($this->muitos)(2);
    Livewire::test(Relatorios::class)->set('busca', 'Bia')->set('iniciais', true)->call('baixar', 'xlsx')->assertFileDownloaded('atendimentos-2026-12-01-a-2026-12-31.xlsx');
    $registro = RelatorioBaixado::sole();

    expect($registro)->user_id->toBe($this->user->id)->formato->toBe('xlsx')->linhas->toBe(2)->so_iniciais->toBeTrue()
        ->and($registro->de->toDateString())->toBe('2026-12-01')->and(json_encode($registro->getAttributes()))->not->toContain('Bia');
});

it('sem período, o arquivo leva o dia de hoje', function () {
    Livewire::test(Relatorios::class)->set('r', 'devedores')->call('baixar', 'csv')->assertFileDownloaded('devedores-2026-12-21.csv');
    expect(RelatorioBaixado::sole()->de)->toBeNull();
});

it('baixa o PDF com o período e o profissional escolhidos', function () {
    Http::fake(['*' => Http::response('%PDF-')]);
    $this->ana->update(['name' => 'Ana Fictícia']);
    atendido($this->ana);

    Livewire::test(Relatorios::class)->set('profissional', (string) $this->ana->id)->set('busca', 'Bia')->call('baixar', 'pdf')->assertFileDownloaded('atendimentos-2026-12-01-a-2026-12-31.pdf', '%PDF-');
    // O nome buscado não vai para o cabeçalho: vazaria quem baixou só com as iniciais.
    Http::assertSent(fn ($p) => str_contains($p->body(), '01/12/2026 a 31/12/2026 · Ana Fictícia · com busca'));
});

it('PDF grande demais ou com o conversor fora do ar avisa e não registra', function () {
    Http::fake(['*' => Http::response('', 500)]);
    atendido($this->ana);
    Livewire::test(Relatorios::class)->call('baixar', 'pdf')->assertNotified('Não foi possível gerar o PDF agora. Tente novamente.')->assertNoFileDownloaded();
    Http::assertSentCount(1);

    ($this->muitos)(ArquivoPdf::LIMITE);
    Livewire::test(Relatorios::class)->call('baixar', 'pdf')->assertNotified('São muitas linhas para PDF. Baixe em Excel ou use um período menor.')->assertNoFileDownloaded();
    Http::assertSentCount(1);
    expect(RelatorioBaixado::count())->toBe(0);
});

it('avisa quando não há nada', function () {
    Livewire::test(Relatorios::class)->assertSee('Nada neste período. Tente outras datas.')
        ->set('busca', 'xyz')->assertSee('Nada encontrado para esta busca.')
        ->set('r', 'devedores')->assertSee('Nada por aqui.');
});

it('no menu do computador, fica depois do Mapa', function () {
    $this->get('/relatorios')->assertSeeInOrder(['es-dock', 'Início', 'Agenda', 'Pacientes', 'Fichas', 'Mapa', 'Relatórios', 'Atendimento'], false);
});

it('o profissional escolhido não filtra, escondido, o relatório que não tem esse filtro', function () {
    $this->ana->update(['name' => 'Ana Fictícia']);
    $duda = profissional($this->conta);
    $duda->update(['name' => 'Duda Fictícia']);
    atendido($this->ana);
    atendido($duda);

    $tela = Livewire::test(Relatorios::class)->set('profissional', (string) $this->ana->id)->set('r', 'producao');
    expect(($this->baixado)($tela->call('baixar', 'csv')))->toContain('Ana Fictícia')->toContain('Duda Fictícia');
    // Ao voltar, a escolha continua, agora à vista.
    $tela->set('r', 'atendimentos')->assertSet('profissional', (string) $this->ana->id);
});

it('todo relatório abre e baixa nos três formatos', function (Relatorio $r) {
    Http::fake(['*' => Http::response('%PDF-1.4 teste')]);
    atendido($this->ana, '2026-01-10 09:00');
    atendido($this->ana, dados: ['status' => 'faltou']);
    pacoteVendido($this->user);

    $tela = Livewire::withQueryParams(['r' => $r->value])->test(Relatorios::class)->assertSeeHtml('<h1>'.$r->definicao()->titulo().'</h1>');
    foreach (['csv', 'xlsx', 'pdf'] as $formato) {
        $tela->call('baixar', $formato)->assertHasNoErrors();
    }
    expect(RelatorioBaixado::pluck('formato')->all())->toBe(['csv', 'xlsx', 'pdf']);
})->with(Relatorio::cases());
