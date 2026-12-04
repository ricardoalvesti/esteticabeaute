<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Fichas\EtiquetaImagem;
use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\Exceptions\FichaTravada;
use App\Domain\Fichas\FichaFluxo;
use App\Filament\Clinica\Resources\Fichas\Pages\Aplicacao;
use App\Support\Fuso;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
});

function pontos(float $u = 4): array
{
    return [['id' => 'a', 'v' => 'f', 'x' => 100, 'y' => 50, 'u' => $u]];
}

it('mantém um só mapa por ficha em unidades, com a tabela anatômica', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f) {
        FichaFluxo::registrarAplicacao($f, ['aplicada_em' => Fuso::hoje(), 'pontos' => pontos()], $this->user);
        $m = FichaFluxo::registrarAplicacao($f, ['aplicada_em' => Fuso::hoje(), 'pontos' => pontos(6), 'lote' => 'L2'], $this->user);

        expect($f->mapas()->count())->toBe(1)->and($m->unidade)->toBe('U')->and($m->conjunto_regioes)->toBe('foto')
            ->and($m->total_unidades)->toEqual(6)->and($m->lote)->toBe('L2')->and($m->paciente_id)->toBe($f->paciente_id);
    });
});

it('guarda cada sessão do bioestimulador separada', function () {
    $f = assinar($this->conta, fichaPronta($this->conta, 'bioestimulador'));

    comoConta($this->conta, function () use ($f) {
        $dados = fn ($n) => ['aplicada_em' => Fuso::hoje(), 'pontos' => [], 'rastreio' => ['sessao' => ['regiao' => 'Malar', 'frascos' => $n]]];
        FichaFluxo::registrarAplicacao($f, $dados(2), $this->user, 1);
        FichaFluxo::registrarAplicacao($f, $dados(1), $this->user, 2);

        expect($f->mapas()->orderBy('sessao')->pluck('total_unidades')->all())->toEqual([2, 1])
            ->and($f->mapas()->first()->unidade)->toBe('frasco')
            ->and(fn () => FichaFluxo::registrarAplicacao($f, $dados(1), $this->user))->toThrow(FichaInvalida::class);
    });
});

it('recusa rascunho e recepção', function () {
    $rascunho = fichaPronta($this->conta);
    $assinada = assinar($this->conta, fichaPronta($this->conta));
    $recepcao = criarUsuario($this->conta, PapelUsuario::Recepcao);
    $this->conta->update(['fichas_recepcao_preenche' => true]);

    comoConta($this->conta, function () use ($rascunho, $assinada, $recepcao) {
        expect(fn () => FichaFluxo::registrarAplicacao($rascunho, ['aplicada_em' => Fuso::hoje(), 'pontos' => []], $this->user))->toThrow(FichaTravada::class)
            ->and(fn () => FichaFluxo::registrarAplicacao($assinada, ['aplicada_em' => Fuso::hoje(), 'pontos' => []], $recepcao))->toThrow(FichaInvalida::class);
    });

    $this->actingAs($recepcao->fresh())->get("/fichas/{$assinada->id}/aplicacao")->assertForbidden();
});

it('abre a tela dos três tipos', function (string $chave, string $texto) {
    $f = assinar($this->conta, fichaPronta($this->conta, $chave));

    $this->actingAs($this->user)->get("/fichas/{$f->id}/aplicacao")->assertOk()->assertSee($texto);
})->with([['toxina', 'Região anatômica'], ['acido_hialuronico', 'Plano de aplicação'], ['bioestimulador', '3ª sessão']]);

it('registra pela tela, com o produto informado antes já preenchido', function () {
    $f = assinar($this->conta, fichaPronta($this->conta, 'bioestimulador', ['nome' => 'Produto X', 'lote' => 'L9', 'validade' => '08/2027']));
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    $this->actingAs($this->user);
    app(ContaAtual::class)->definirId($this->conta->id);

    Livewire::withQueryParams(['sessao' => 2])->test(Aplicacao::class, ['record' => $f->id])
        ->assertFormSet(['produto' => 'Produto X', 'lote' => 'L9'])
        ->fillForm(['sessao_regiao' => 'Mandíbula', 'sessao_frascos' => 2])
        ->call('salvar')->assertHasNoFormErrors();

    $m = $f->mapas()->first();
    expect($m->sessao)->toBe(2)->and($m->rastreio['sessao']['regiao'])->toBe('Mandíbula')->and($m->validade->format('Y-m-d'))->toBe('2027-08-31');
});

it('guarda a foto da etiqueta reduzida e só a mostra à própria clínica', function () {
    $f = assinar($this->conta, fichaPronta($this->conta, 'acido_hialuronico'));
    $img = imagecreatetruecolor(2000, 1000);
    ob_start();
    imagepng($img);
    $bytes = (string) ob_get_clean();

    $m = comoConta($this->conta, function () use ($f, $bytes) {
        $m = FichaFluxo::registrarAplicacao($f, ['aplicada_em' => Fuso::hoje(), 'pontos' => []], $this->user);
        FichaFluxo::guardarEtiqueta($m, 2, $bytes, $this->user);

        return $m->fresh();
    });

    expect(getimagesizefromstring(Storage::disk('docs')->get($m->fotos_etiquetas[2]))[0])->toBe(1000)
        ->and(fn () => EtiquetaImagem::preparar('lixo'))->toThrow(InvalidArgumentException::class);

    $url = "/fichas/{$f->id}/mapas/{$m->id}/etiquetas/2";
    $this->actingAs($this->user)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->actingAs(criarUsuario(criarConta('Outra')))->get($url)->assertNotFound();
});
