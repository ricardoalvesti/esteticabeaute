<?php

use App\Domain\Plataforma\ContatoDoSite;
use App\Domain\Plataforma\Models\AdministradorPlataforma;
use App\Filament\Auth\Entrar;
use App\Filament\Plataforma\Pages\ConfiguracaoSite;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/../Support.php';

it('abre a página inicial para todos, sem cookies, com o caminho para entrar', function () {
    $resposta = $this->get('/')->assertOk()->assertSee('Beleza é cuidar de cada detalhe')->assertSee('href="'.url('/login').'"', false);

    expect($resposta->headers->getCookies())->toBe([]);

    $this->actingAs(criarUsuario(criarConta()))->get('/')->assertOk()->assertSee('Beleza é cuidar de cada detalhe');
});

it('leva quem já entrou direto ao Início ao tocar em Entrar', function () {
    $this->actingAs(criarUsuario(criarConta()))->get('/login')->assertRedirect(url('/entrar'));
});

it('leva ao Início depois de entrar com a senha', function () {
    Filament::setCurrentPanel('clinica');
    $user = criarUsuario(criarConta());
    $user->update(['password' => 'senha-certa-1']);

    Livewire::test(Entrar::class)->fillForm(['email' => $user->email, 'password' => 'senha-certa-1'])->call('authenticate')
        ->assertRedirect(url('/entrar'));
});

it('usa /entrar como caminho curto para o Início, que pede a entrada', function () {
    $this->get('/entrar')->assertRedirect('/inicio');
    $this->get('/inicio')->assertRedirect('/login');
});

it('esconde o Fale conosco enquanto não há número', function () {
    $this->get('/')->assertOk()->assertDontSee('Fale conosco')->assertDontSee('wa.me');
});

it('abre o WhatsApp definido na plataforma com a mensagem pronta', function () {
    ContatoDoSite::gravar('(85) 98811-2233', null);

    $link = 'https://wa.me/5585988112233?text='.rawurlencode('Olá! Gostaria de mais informações sobre o Harmonisys');
    $this->get('/')->assertOk()->assertSee('Fale conosco')->assertSee('href="'.$link.'"', false)->assertDontSee('Pedir demonstração');
});

it('entende o número de vários jeitos e recusa o incompleto', function (?string $digitado, ?string $esperado) {
    expect(ContatoDoSite::limpar($digitado))->toBe($esperado);
})->with([
    ['(85) 98811-2233', '85988112233'],
    ['+55 85 98811-2233', '85988112233'],
    ['085988112233', '85988112233'],
    ['5585988112233', '85988112233'],
    ['(55) 98811-2233', '55988112233'],
    ['(85) 3222-1100', '8532221100'],
    ['98811-2233', null],
    ['', null],
    [null, null],
]);

it('salva o WhatsApp e a mensagem no backoffice', function () {
    Filament::setCurrentPanel('plataforma');
    $this->actingAs(AdministradorPlataforma::create(['name' => 'Admin', 'email' => 'admin@plataforma.test', 'password' => 'senha-de-teste']), 'plataforma');

    Livewire::test(ConfiguracaoSite::class)
        ->assertSchemaStateSet(['mensagem' => ContatoDoSite::MENSAGEM_PADRAO])
        ->fillForm(['whatsapp' => '98811-2233'])->call('salvar')->assertHasFormErrors(['whatsapp'])
        ->fillForm(['whatsapp' => '+55 85 98811-2233', 'mensagem' => 'Oi, vim pelo site & quero conhecer'])->call('salvar')
        ->assertHasNoFormErrors()->assertNotified('Configuração salva')
        ->assertSchemaStateSet(['whatsapp' => '(85) 98811-2233']);

    expect(ContatoDoSite::atual()->link())->toBe('https://wa.me/5585988112233?text='.rawurlencode('Oi, vim pelo site & quero conhecer'));

    Livewire::test(ConfiguracaoSite::class)->fillForm(['whatsapp' => '', 'mensagem' => ''])->call('salvar')->assertHasNoFormErrors();
    expect(ContatoDoSite::atual())->link()->toBeNull()->mensagem->toBe(ContatoDoSite::MENSAGEM_PADRAO);
});

it('não deixa a clínica configurar a página inicial', function () {
    $this->actingAs(criarUsuario(criarConta()))->get('/plataforma/pagina-inicial')->assertRedirect();
});

it('traz o que os buscadores precisam, sempre com o endereço oficial', function () {
    config(['app.url' => 'https://oficial.test']);
    $html = (string) $this->get('/')->assertOk()->assertHeaderMissing('X-Robots-Tag')->getContent();

    expect($html)->toContain('<title>Harmonisys: sistema para clínicas de estética e saúde</title>')
        ->toContain('<link rel="canonical" href="https://oficial.test/">')
        ->toContain('<meta property="og:image" content="https://oficial.test/img/site/compartilhar.jpg">')
        ->and(substr_count($html, '<h1'))->toBe(1)
        ->and(is_file(base_path('public/img/site/compartilhar.jpg')))->toBeTrue();

    $dados = json_decode((string) str($html)->betweenFirst('<script type="application/ld+json">', '</script>'), true, flags: JSON_THROW_ON_ERROR);
    expect(collect($dados['@graph'])->pluck('@type')->all())->toBe(['Organization', 'WebSite', 'SoftwareApplication', 'FAQPage']);

    foreach ($dados['@graph'][3]['mainEntity'] as $duvida) {
        expect($html)->toContain('<summary>'.e($duvida['name']).'</summary>')->toContain(e($duvida['acceptedAnswer']['text']));
    }

    $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')->assertSee('Sitemap: https://oficial.test/sitemap.xml');
    $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>https://oficial.test/</loc>', false);
    expect(is_file(base_path('public/robots.txt')))->toBeFalse();
});

it('deixa a entrada e o sistema fora dos buscadores', function (string $url) {
    $this->get($url)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
})->with(['/login', '/plataforma/login', '/pacientes', '/portal/link-indisponivel']);
