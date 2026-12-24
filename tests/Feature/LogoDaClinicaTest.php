<?php

use App\Domain\Acesso\PapelUsuario;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\LogoDaClinica;
use App\Filament\Clinica\Pages\Configuracoes;
use App\Support\ConversorPdf;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
    Filament::setCurrentPanel(Filament::getPanel('clinica'));
    app(ContaAtual::class)->definirId($this->conta->id);
    $this->actingAs($this->user);
    $this->imagem = fn (int $w = 1200, int $h = 300, string $nome = 'logo.png') => UploadedFile::fake()->image($nome, $w, $h);
});

it('envia a logo, que passa a valer nos documentos, sem cortar', function () {
    Livewire::test(Configuracoes::class)->assertSet('usar', 'sistema')
        ->set('arquivo', ($this->imagem)())->assertSet('usar', 'clinica')->call('salvar')->assertNotified('Logo salva');
    $conta = $this->conta->fresh();

    expect($conta->usa_logo_propria)->toBeTrue()->and($conta->logo_path)->toStartWith("logos/{$conta->id}/");
    [$w, $h, $tipo] = getimagesizefromstring(Storage::disk('docs')->get($conta->logo_path));
    expect([$w, $h, $tipo])->toBe([600, 150, IMAGETYPE_PNG])
        ->and(LogoDaClinica::dataUri($conta))->toStartWith('data:image/png;base64,');
});

it('mantém o fundo transparente', function () {
    $img = imagecreatetruecolor(100, 100);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    ob_start();
    imagepng($img);
    $feita = imagecreatefromstring(LogoDaClinica::preparar((string) ob_get_clean()));

    expect((imagecolorat($feita, 5, 5) >> 24) & 0x7F)->toBe(127);
});

it('trocar a logo apaga a anterior; voltar para a padrão guarda a imagem; remover apaga', function () {
    $tela = Livewire::test(Configuracoes::class)->set('arquivo', ($this->imagem)())->call('salvar');
    $primeira = $this->conta->fresh()->logo_path;
    $tela->set('arquivo', ($this->imagem)(300, 300))->call('salvar');
    $segunda = $this->conta->fresh()->logo_path;
    Storage::disk('docs')->assertMissing($primeira)->assertExists($segunda);

    $tela->set('usar', 'sistema')->call('salvar');
    expect(LogoDaClinica::dataUri($this->conta->fresh()))->toStartWith('data:image/svg+xml')->and($this->conta->fresh()->logo_path)->toBe($segunda);

    $tela->call('remover');
    Storage::disk('docs')->assertMissing($segunda);
    expect($this->conta->fresh())->logo_path->toBeNull()->usa_logo_propria->toBeFalse();
});

it('recusa o que não é PNG ou JPG, ou passa de 2 MB', function (Closure $arquivo) {
    Livewire::test(Configuracoes::class)->set('arquivo', $arquivo())->assertNotified()->assertSet('arquivo', null)->assertSet('usar', 'sistema');
    expect($this->conta->fresh()->logo_path)->toBeNull();
})->with([
    'svg' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>')],
    'texto com nome de imagem' => [fn () => UploadedFile::fake()->createWithContent('logo.png', 'não é imagem')],
    'grande' => [fn () => UploadedFile::fake()->image('logo.png', 100, 100)->size(2100)],
]);

it('não salva "logo da clínica" sem imagem', function () {
    Livewire::test(Configuracoes::class)->set('usar', 'clinica')->call('salvar')->assertNotified('Escolha a imagem da logo.');
    expect($this->conta->fresh()->usa_logo_propria)->toBeFalse();
});

it('arquivo sumido usa a logo do sistema', function () {
    $this->conta->update(['logo_path' => 'logos/1/x.png', 'usa_logo_propria' => true]);
    expect(LogoDaClinica::dataUri($this->conta))->toStartWith('data:image/svg+xml');
});

it('só o administrador entra', function (PapelUsuario $papel) {
    $this->actingAs(criarUsuario($this->conta, $papel))->get('/configuracoes')->assertForbidden();
})->with([PapelUsuario::Recepcao, PapelUsuario::Profissional]);

it('a lista de configurações aparece em todas as telas, e o menu tem só Equipe e Configurações', function (string $url) {
    $resposta = $this->get($url)->assertOk()->assertSeeInOrder(['fi-page-sub-navigation', 'Logo da clínica', 'Agenda', 'Fichas', 'Lembretes', 'Formas de pagamento', 'Notas fiscais'], false);
    $menu = str($resposta->getContent())->after('class="es-dock"')->toString();
    expect($menu)->toContain('/configuracoes"')->toContain('/equipe"')
        ->not->toContain('/configurar-')->not->toContain('/formas-de-pagamento"')->not->toContain('/configuracao-fiscal"');
})->with(['/configuracoes', '/configurar-agenda', '/configurar-fichas', '/configurar-lembretes', '/formas-de-pagamento', '/formas-de-pagamento/nova', '/configuracao-fiscal']);

it('todo PDF tem rodapé com data, hora, usuário, página e sistema', function () {
    Http::fake(['*' => Http::response('%PDF-')]);
    $this->travelTo(Carbon::parse('2026-12-21 15:00'));
    $this->user->update(['name' => 'Ana <b>Fictícia']);
    ConversorPdf::deHtml('<p>oi</p>');

    Http::assertSent(function ($p) {
        foreach (['footer.html', 'Impresso em <b>21/12/2026 às 12:00</b> por <b>Ana &lt;b&gt;Fictícia</b>', 'class="pageNumber"', 'class="totalPages"', 'aria-label="Harmonisys"', 'Estética &amp; Saúde', 'Guarde com cuidado'] as $trecho) {
            expect($p->body())->toContain($trecho);
        }

        return true;
    });
});

it('a logo vem antes do nome da clínica em todos os PDFs', function (string $view) {
    expect(file_get_contents(resource_path("views/pdf/{$view}.blade.php")))->toContain("@include('pdf.partials.marca'");
    $html = view('pdf.partials.marca', ['conta' => $this->conta])->render();
    expect($html)->toContain('src="data:image/svg+xml')->toMatch('/<img.*'.preg_quote(e($this->conta->nome), '/').'/s');
})->with(['ficha', 'indicacao-suplementacao', 'mapa-aplicacao', 'solicitacao-exames', 'nota', 'relatorio']);

it('no celular, configurar a agenda não marca o botão Agenda', function () {
    $botao = fn (string $url) => (string) str($this->get($url)->assertOk()->getContent())->after('class="es-navmovel"')->match('#<a href="[^"]*/agenda"[^>]*class="([^"]*)"#');

    expect($botao('/agenda'))->toContain('ativo')->and($botao('/configurar-agenda'))->not->toContain('ativo');
});
