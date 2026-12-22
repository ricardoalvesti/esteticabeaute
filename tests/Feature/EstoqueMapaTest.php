<?php

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Contas\ContaAtual;
use App\Domain\Estoque\ConsumoDoMapa;
use App\Domain\Estoque\EstoqueFluxo;
use App\Domain\Estoque\Models\EstoqueMovimento;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Produtos\Models\Marca;
use App\Domain\Produtos\Models\Produto;
use App\Support\Fuso;
use Illuminate\Support\Carbon;

require_once __DIR__.'/../EstoqueSupport.php';
require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);
    ligarEstoque();
    $this->p = produtoControlado(['descricao' => 'Toxina 100', 'marca_id' => Marca::create(['nome' => 'Marca Fictícia'])->id]);
    comprar($this->user, $this->p, ['quantidade' => 2]);
    $this->pontos = fn (int ...$us) => collect($us)->map(fn ($u, $i) => ['id' => (string) $i, 'x' => 90 + $i * 10, 'y' => 60, 'r' => $i + 1, 'u' => $u])->all();
    $this->mapa = fn (array $dados = []) => MapaAplicacao::create($dados + ['paciente_id' => Paciente::firstOrCreate(['nome' => 'Ana'])->id,
        'aplicada_em' => Fuso::hoje(), 'produto' => 'toxina 100 · marca fictícia', 'pontos' => ($this->pontos)(25, 15)]);
    $this->saldo = fn ($p = null) => EstoqueFluxo::saldo($p ?? $this->p) / 100;
});

it('salvar o mapa dá baixa; editar ajusta; salvar igual não mexe', function () {
    $m = ($this->mapa)();
    expect(($this->saldo)())->toBe(160)->and(EstoqueMovimento::whereNotNull('mapa_aplicacao_id')->sole()->registrado_por)->toBe($this->user->id);

    $m->fresh()->update(['observacoes' => 'Sem mudança']);
    expect(EstoqueMovimento::whereNotNull('mapa_aplicacao_id')->count())->toBe(1);

    $m->fresh()->update(['pontos' => ($this->pontos)(50)]);
    expect(($this->saldo)())->toBe(150);

    $m->fresh()->update(['produto' => null]);
    expect(($this->saldo)())->toBe(200);
});

it('excluir o mapa devolve', function () {
    ($this->mapa)()->delete();

    expect(($this->saldo)())->toBe(200)->and(EstoqueMovimento::whereNotNull('estornado_em')->sole()->motivo_estorno)->toBe('Mapa excluído');
});

it('se a baixa falhar, o mapa não fica salvo', function () {
    EstoqueMovimento::creating(fn () => throw new RuntimeException('falhou'));

    expect(fn () => ($this->mapa)())->toThrow(RuntimeException::class)->and(MapaAplicacao::count())->toBe(0);
});

it('aceita só a descrição, se ela for única', function () {
    ($this->mapa)(['produto' => 'Toxina 100']);
    expect(($this->saldo)())->toBe(160);

    produtoControlado(['descricao' => 'Toxina 100', 'marca_id' => Marca::create(['nome' => 'Outra'])->id]);
    $m = ($this->mapa)(['produto' => 'Toxina 100']);
    expect(($this->saldo)())->toBe(160)->and(ConsumoDoMapa::de($m)['semCadastro'])->toBe(['Toxina 100']);
});

it('produto de outra unidade ou sem cadastro não dá baixa', function (array $dados) {
    $m = ($this->mapa)($dados);

    expect(($this->saldo)())->toBe(200)->and(ConsumoDoMapa::de($m)['linhas'])->toBe([]);
})->with([[['unidade' => 'mL']], [['produto' => 'Inventado']]]);

it('mapa de antes do controle não mexe, nem quando editado hoje', function () {
    $this->p->update(['controla_estoque_desde' => '2026-12-15 12:00']);
    $m = ($this->mapa)(['aplicada_em' => '2026-12-10']);
    $m->fresh()->update(['observacoes' => 'Revisto']);

    expect(($this->saldo)())->toBe(200);
});

it('desligar o controle não desfaz as baixas de um mapa editado depois', function () {
    $m = ($this->mapa)();
    $this->conta->update(['controla_estoque' => false]);
    $m->fresh()->update(['pontos' => ($this->pontos)(1)]);

    expect(($this->saldo)())->toBe(160);
});

it('em mL separa os produtos por região e pelas linhas livres', function () {
    [$g1, $g2] = [produtoControlado(['descricao' => 'Gel 1', 'unidade' => 'mL', 'conteudo' => 1]), produtoControlado(['descricao' => 'Gel 2', 'unidade' => 'mL', 'conteudo' => 1])];
    comprar($this->user, $g1, ['quantidade' => 5, 'lote' => 'X1']);
    comprar($this->user, $g2, ['quantidade' => 5]);

    ($this->mapa)(['unidade' => 'mL', 'produto' => 'Gel 1', 'pontos' => [['id' => '1', 'x' => 90, 'y' => 60, 'r' => 1, 'u' => 0.5], ['id' => '2', 'x' => 100, 'y' => 60, 'r' => 2, 'u' => 0.35]],
        'rastreio' => ['produtos' => [2 => 'Gel 2'], 'extras' => [['nome' => 'Mento', 'produto' => 'Gel 2', 'qtd' => 1], []]]]);

    expect(($this->saldo)($g1))->toBe(4.5)->and(($this->saldo)($g2))->toBe(3.65);
});

it('dois produtos nas etiquetas e região sem produto: não adivinha', function () {
    $g1 = produtoControlado(['descricao' => 'Gel 1', 'unidade' => 'mL', 'conteudo' => 1]);
    produtoControlado(['descricao' => 'Gel 2', 'unidade' => 'mL', 'conteudo' => 1]);
    $m = ($this->mapa)(['unidade' => 'mL', 'produto' => 'Gel 1', 'pontos' => [['id' => '1', 'x' => 90, 'y' => 60, 'r' => 1, 'u' => 1]],
        'rastreio' => ['mostrar' => true, 'etiquetas' => [['produto' => 'Gel 1', 'lote' => 'A'], ['produto' => 'Gel 2', 'lote' => 'B']]]]);

    expect(($this->saldo)($g1))->toEqual(0)->and(ConsumoDoMapa::de($m)['semCadastro'])->toBe(['região sem produto']);
});

it('sessões descontam frascos inteiros, pelo conteúdo de cada um', function () {
    ($this->mapa)(['unidade' => 'frasco', 'pontos' => [], 'rastreio' => ['sessao' => ['regiao' => 'Face', 'frascos' => '1,5']]]);

    expect(($this->saldo)())->toBe(50);
});

it('o lote informado no mapa é o que sai', function () {
    comprar($this->user, $this->p, ['lote' => 'B2', 'validade' => Carbon::parse('2028-01-31')]);
    ($this->mapa)(['lote' => 'b2']);

    expect(EstoqueMovimento::whereNotNull('mapa_aplicacao_id')->sole()->lote->lote)->toBe('B2');
});

it('aplicação registrada na ficha também dá baixa', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));
    app(ContaAtual::class)->definirId($this->conta->id);
    FichaFluxo::registrarAplicacao($f, ['produto' => 'Toxina 100', 'pontos' => ($this->pontos)(30)], $this->user);
    FichaFluxo::registrarAplicacao($f, ['produto' => 'Toxina 100', 'pontos' => ($this->pontos)(20)], $this->user);

    expect(($this->saldo)())->toBe(180);
});

it('mexer em outra coisa do mapa nunca devolve o que saiu', function (Closure $mudar) {
    $m = ($this->mapa)();
    $mudar->call($this);
    $m->fresh()->update(['observacoes' => 'Só uma anotação']);
    expect(($this->saldo)())->toBe(160);

    // Mudou a quantidade: acerta, se ainda dá para saber o produto; senão deixa como está.
    $m->fresh()->update(['pontos' => ($this->pontos)(50)]);
    expect(($this->saldo)())->toBeIn([150, 160]);
})->with([
    'produto desmarcado e marcado de novo' => [function () {
        EstoqueFluxo::configurar(true, []);
        $this->travel(10)->days();
        EstoqueFluxo::configurar(true, [$this->p->id]);
    }],
    'produto renomeado' => [fn () => $this->p->update(['descricao' => 'Outro nome'])],
    'outro produto com o mesmo nome' => [fn () => Produto::create($this->p->only('descricao', 'marca_id', 'unidade'))],
]);

it('mapa feito com o controle desligado, ou antes de ligar, não entra depois', function () {
    EstoqueFluxo::configurar(false, []);
    $m = ($this->mapa)();
    $this->travel(2)->hours();
    EstoqueFluxo::configurar(true, [$this->p->id]);
    EstoqueFluxo::contar($this->p, 10000, $this->user);

    $m->fresh()->update(['pontos' => ($this->pontos)(50)]);
    expect(($this->saldo)())->toBe(100);

    ($this->mapa)();
    expect(($this->saldo)())->toBe(60);
});
