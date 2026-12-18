<?php

use App\Domain\Aplicacao\Models\MapaAplicacao;
use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Fichas\Exceptions\FichaInvalida;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\Models\FichaModelo;
use App\Domain\Mensagens\Models\MensagemPronta;
use App\Domain\Pacientes\Models\Paciente;
use App\Filament\Clinica\Resources\FichaModelos\Pages\EditFichaModelo;
use App\Filament\Clinica\Resources\FichaModelos\Pages\ListFichaModelos;
use App\Filament\Clinica\Resources\Fichas\FichaResource;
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

it('com agulha fixa no modelo, toda região com ponto recebe agulha', function () {
    comoConta($this->conta, fn () => FichaModelo::where('chave', 'toxina')->first()->update(['instrumento' => 'agulha']));
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f) {
        $m = FichaFluxo::registrarAplicacao($f, ['aplicada_em' => Fuso::hoje(), 'pontos' => [['id' => 'a', 'v' => 'f', 'x' => 100, 'y' => 50, 'u' => 4]]], $this->user);
        $r = $m->pontos[0]['r'];

        expect($m->rastreio['instr'])->toBe([$r => 'A']);
    });
});

it('modelo sem termo de revogação não deixa revogar', function () {
    comoConta($this->conta, fn () => FichaModelo::where('chave', 'toxina')->first()->update(['termo_revogacao' => '']));
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f) {
        expect($f->fresh()->temRevogacao())->toBeFalse()
            ->and(fn () => FichaFluxo::revogar($f, assinaturaPng(), null, $this->user))->toThrow(FichaInvalida::class);
    });
});

it('reaproveita as respostas da última ficha do mesmo modelo', function () {
    $antiga = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($antiga) {
        $paciente = $antiga->paciente;
        $modelo = $antiga->modelo;
        $base = FichaFluxo::ultimaAnamnese($paciente, $modelo);
        $nova = FichaFluxo::criar($paciente, $modelo, null, $this->user, $base);

        expect($base->id)->toBe($antiga->id)
            ->and($nova->fresh()->respostas)->toEqual($antiga->fresh()->respostas)
            ->and($nova->fresh()->rascunho())->toBeTrue();
    });
});

it('ficha aberta pelo agendamento continua e, finalizada, marca o atendimento como realizado', function () {
    $f = fichaPronta($this->conta);

    comoConta($this->conta, function () use ($f) {
        $a = Atendimento::create(['paciente_id' => $f->paciente_id, 'data_hora' => Fuso::hoje()->setTime(10, 0)]);
        expect(FichaResource::urlDoAtendimento($a->id))->toContain('atendimento='.$a->id);

        $f->update(['atendimento_id' => $a->id]);
        expect(FichaResource::urlDoAtendimento($a->id))->toContain((string) $f->id);
    });

    $f = assinar($this->conta, $f);

    comoConta($this->conta, function () use ($f) {
        FichaFluxo::registrarAplicacao($f, ['aplicada_em' => Fuso::hoje(), 'pontos' => [['id' => 'a', 'v' => 'f', 'x' => 100, 'y' => 50, 'u' => 4]]], $this->user);
        FichaFluxo::finalizar($f, $this->user, assinaturaPng(), 'CRBM', '1');

        expect($f->atendimento->fresh()->status)->toBe(StatusAtendimento::Realizado);
    });
});

it('guarda desenho, fotos e foto de fundo só da pasta da própria ficha', function () {
    comoConta($this->conta, fn () => FichaModelo::where('chave', 'toxina')->first()->update(['mapa_fundo' => 'paciente', 'permite_desenho' => true, 'permite_fotos' => true]));
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, function () use ($f, &$caminho) {
        $img = imagecreatetruecolor(200, 260);
        ob_start();
        imagejpeg($img);
        $caminho = FichaFluxo::guardarImagemMapa($f, (string) ob_get_clean(), $this->user);
        $alheio = 'mapas/'.$this->conta->id.'/999999/'.str_repeat('a', 40).'.jpg';

        $m = FichaFluxo::registrarAplicacao($f, [
            'aplicada_em' => Fuso::hoje(), 'pontos' => [],
            'foto_fundo_path' => $caminho,
            'tracos' => [[[10, 10], [20, 20], [30, 25]], [[5, 5]]],
            'fotos' => [['p' => $caminho, 'rotulo' => 'antes'], ['p' => $alheio, 'rotulo' => 'depois']],
        ], $this->user);

        expect($m->foto_fundo_path)->toBe($caminho)
            ->and($m->tracos)->toHaveCount(1)
            ->and($m->fotos)->toBe([['p' => $caminho, 'rotulo' => 'antes']]);

        Storage::disk('docs')->assertExists($caminho);
    });

    $this->actingAs($this->user)->get(route('fichas.imagem', ['id' => $f->id, 'p' => $caminho]))->assertOk();
    $this->actingAs($this->user)->get(route('fichas.imagem', ['id' => $f->id, 'p' => '../.env']))->assertNotFound();
});

it('PDF mostra só as regiões com aplicação', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));

    comoConta($this->conta, fn () => FichaFluxo::registrarAplicacao($f, ['aplicada_em' => Fuso::hoje(), 'pontos' => [['id' => 'a', 'v' => 'f', 'x' => 100, 'y' => 50, 'u' => 4]]], $this->user));

    $html = comoConta($this->conta, fn () => view('pdf.partials.tabela-anatomica', ['mapa' => $f->mapas()->first(), 'unidade' => 'U'])->render());

    expect(substr_count($html, '<tr'))->toBe(3); // cabeçalho, uma região, total
});

it('mensagem pronta troca as variáveis e monta o link do WhatsApp', function () {
    comoConta($this->conta, function () {
        $p = Paciente::create(['nome' => 'Ana Souza', 'telefone' => '(85) 99999-0000']);
        $a = Atendimento::create(['paciente_id' => $p->id, 'data_hora' => Fuso::hoje()->setTime(14, 30)]);
        $m = MensagemPronta::create(['nome' => 'Confirmar', 'tipo' => 'confirmacao', 'texto' => 'Olá, {paciente}! Confirma {data} às {hora}?']);

        expect($m->montar($p, $a))->toBe('Olá, Ana! Confirma '.Fuso::hoje()->format('d/m').' às 14:30?')
            ->and($m->link($p, $a))->toStartWith('https://wa.me/55')
            ->and(MensagemPronta::doTipo('confirmacao')?->id)->toBe($m->id);
    });
});

it('inativar modelo volta para a lista atualizada', function () {
    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));

    $modelo = comoConta($this->conta, fn () => FichaModelo::where('chave', 'toxina')->first());

    comoConta($this->conta, function () use ($modelo) {
        Livewire::test(EditFichaModelo::class, ['record' => $modelo->getRouteKey()])
            ->fillForm(['ativo' => false])->call('save')->assertHasNoFormErrors()
            ->assertRedirect(\App\Filament\Clinica\Resources\FichaModelos\FichaModeloResource::getUrl('index'));

        Livewire::test(ListFichaModelos::class)->filterTable('ativo', false)->assertCanSeeTableRecords([$modelo->fresh()]);
    });
});
