<?php

use App\Domain\Contas\ContaAtual;
use App\Domain\Financeiro\VendaFluxo;
use App\Domain\Fiscal\Canais\Simulado;
use App\Domain\Fiscal\Jobs\EmitirNota;
use App\Domain\Fiscal\Models\NotaFiscal;
use App\Domain\Fiscal\NotaFluxo;
use App\Domain\Fiscal\NotaInvalida;
use App\Domain\Fiscal\PendenciasFiscais;
use App\Domain\Fiscal\RespostaFiscal;
use App\Domain\Fiscal\SituacaoNota;
use App\Domain\Fiscal\TipoNota;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../FiscalSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    app(ContaAtual::class)->definirId($this->conta->id);
});

/** Troca o emissor por um que responde o que o teste mandar. */
function emissorQue(Closure $emitir, ?Closure $consultar = null): object
{
    $falso = new class extends Simulado
    {
        public Closure $emite;

        public ?Closure $consulta = null;

        public int $envios = 0;

        public function emitir(NotaFiscal $nota): RespostaFiscal
        {
            $this->envios++;

            return ($this->emite)($nota);
        }

        public function consultar(NotaFiscal $nota): RespostaFiscal
        {
            return $this->consulta ? ($this->consulta)($nota) : parent::consultar($nota);
        }
    };
    $falso->emite = $emitir;
    $falso->consulta = $consultar;
    app()->instance(Simulado::class, $falso);

    return $falso;
}

it('separa serviço e produto e a soma das notas bate com a venda com desconto', function () {
    configurarFiscal();
    $venda = venderMisto($this->user, 20000, 10001, ['desconto' => 1000]);

    $nfse = emitir($this->user, $venda);
    $nfce = emitir($this->user, $venda, TipoNota::Nfce);

    expect($nfse->situacao)->toBe(SituacaoNota::Autorizada)
        ->and(round($nfse->valor + $nfce->valor, 2))->toBe((float) $venda->total)
        ->and($nfse->itens)->toHaveCount(1)->and($nfse->descricao)->toBe('Serviços de estética')
        ->and($nfce->descricao)->toBeNull()->and($nfce->itens[0]['ncm'])->toBe('33049910')
        ->and([$nfse->numero, $nfce->numero])->toBe([1, 1])
        ->and(Storage::disk('docs')->get($nfse->xml_path))->toContain('SEM VALOR FISCAL');
});

it('lista cada campo que falta e não emite', function () {
    $venda = vender($this->user, 10000);
    $textos = implode(' ', array_column(PendenciasFiscais::da($venda, TipoNota::Nfse), 'texto'));

    expect($textos)->toContain('CNPJ')->toContain('inscrição municipal')->toContain('código de serviço')->toContain('alíquota de ISS');
    expect(fn () => emitir($this->user, $venda))->toThrow(NotaInvalida::class);
    expect(NotaFiscal::count())->toBe(0);
});

it('dois toques criam uma nota e o trabalho repetido não envia de novo', function () {
    configurarFiscal();
    Queue::fake();
    $venda = venderMisto($this->user);
    $a = emitir($this->user, $venda);
    $b = emitir($this->user, $venda);

    expect($b->id)->toBe($a->id)->and(NotaFiscal::count())->toBe(1);
    Queue::assertPushed(EmitirNota::class, 1);

    $falso = emissorQue(fn () => new RespostaFiscal(SituacaoNota::Autorizada, 'X', 'Y'));
    NotaFluxo::processar($a->id);
    NotaFluxo::processar($a->id);
    expect($falso->envios)->toBe(1)->and(emitir($this->user, venderMisto($this->user))->numero)->toBe(2);
});

it('rejeitada é reenviada com o mesmo número e os dados de agora', function () {
    configurarFiscal();
    emissorQue(fn () => new RespostaFiscal(SituacaoNota::Rejeitada, motivo: 'Código de serviço inválido'));
    $venda = venderMisto($this->user);
    $nota = emitir($this->user, $venda);
    expect($nota)->situacao->toBe(SituacaoNota::Rejeitada)->motivo->toBe('Código de serviço inválido');

    app()->forgetInstance(Simulado::class);
    $venda->paciente->update(['nome' => 'Nome Corrigido']);
    $de_novo = emitir($this->user, $venda);
    expect($de_novo)->id->toBe($nota->id)->numero->toBe($nota->numero)->situacao->toBe(SituacaoNota::Autorizada)
        ->and($de_novo->tomador['nome'])->toBe('Nome Corrigido');
});

it('sem resposta fica aguardando; a consulta resolve sem duplicar, e sem dados no log', function () {
    configurarFiscal();
    Log::spy();
    $falso = emissorQue(fn (NotaFiscal $n) => throw new RuntimeException('timeout para '.$n->tomador['nome']));
    $nota = emitir($this->user, venderMisto($this->user));
    expect($nota->situacao)->toBe(SituacaoNota::Enviando)->and(fn () => NotaFluxo::cancelar($nota, $this->user, 'motivo bem explicado aqui'))->toThrow(NotaInvalida::class);
    Log::shouldHaveReceived('warning')->withArgs(fn ($m, $c) => ! str_contains($m.json_encode($c), $nota->tomador['nome']));

    $falso->consulta = fn () => new RespostaFiscal(SituacaoNota::Autorizada, 'X', 'Y');
    NotaFluxo::conferir($nota->id);
    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Autorizada)->and($falso->envios)->toBe(1);
});

it('consulta que não acha reenvia uma vez', function () {
    configurarFiscal();
    emissorQue(fn () => throw new RuntimeException('caiu'));
    $nota = emitir($this->user, venderMisto($this->user));

    $falso = emissorQue(fn () => new RespostaFiscal(SituacaoNota::Autorizada, 'X', 'Y'), fn () => new RespostaFiscal(SituacaoNota::Pendente));
    NotaFluxo::conferir($nota->id);
    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Autorizada)->and($falso->envios)->toBe(1);
});

it('a venda com nota autorizada só cancela depois da nota, e cancelar exige motivo', function () {
    configurarFiscal();
    $venda = venderMisto($this->user, dados: ['condicao' => 'depois']);
    $nota = emitir($this->user, $venda);

    expect(fn () => VendaFluxo::cancelar($venda, $this->user, 'engano'))->toThrow(NotaInvalida::class)
        ->and(fn () => NotaFluxo::cancelar($nota, $this->user, 'curto'))->toThrow(NotaInvalida::class);

    NotaFluxo::cancelar($nota, $this->user, 'Valor digitado errado na venda');
    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Cancelada);
    VendaFluxo::cancelar($venda, $this->user, 'engano');
    expect(fn () => emitir($this->user, $venda->fresh()))->toThrow(NotaInvalida::class);
});

it('o trabalho na fila usa só a própria clínica e a conferência retoma as paradas', function () {
    configurarFiscal();
    Queue::fake();
    $nota = emitir($this->user, venderMisto($this->user));
    $outra = criarConta('Outra');
    app(ContaAtual::class)->definirId($outra->id);

    expect(fn () => (new EmitirNota($outra->id, $nota->id))->handle())->toThrow(ModelNotFoundException::class);
    (new EmitirNota($this->conta->id, $nota->id))->handle();
    expect(app(ContaAtual::class)->id())->toBe($outra->id);

    app(ContaAtual::class)->definirId($this->conta->id);
    expect($nota->fresh()->situacao)->toBe(SituacaoNota::Autorizada);

    $parada = emitir($this->user, venderMisto($this->user));
    $this->travel(6)->minutes();
    $this->artisan('es:notas:conferir')->assertOk();
    Queue::assertPushed(EmitirNota::class, fn ($j) => $j->notaId === $parada->id);
});
