<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->conta = criarConta();
    $this->admin = criarUsuario($this->conta);
});

it('mostra a marca Harmonisys na entrada, no topo e na aba do navegador', function () {
    foreach (['/login', '/plataforma/login'] as $url) {
        $this->get($url)->assertOk()->assertSee('aria-label="Harmonisys"', false);
    }

    $this->get('/login')->assertSee('Estética &amp; Saúde', false);
    $pagina = (string) $this->actingAs($this->admin)->get('/inicio')->assertOk()->getContent();

    expect($pagina)->toContain('aria-label="Harmonisys"')
        ->and((string) str($pagina)->match('#<title>(.*?)</title>#s'))->toContain('Harmonisys');
});

it('mostra o mesmo texto e a logo pulsante na aba de todas as telas', function () {
    $conferir = fn (string $url) => expect((string) $this->get($url)->getContent())
        ->toMatch('#^.*?<title>Harmonisys - Gestão, Estética e Saúde</title>#s')
        ->toContain('esAbaPulsante');

    foreach (['/', '/login', '/plataforma/login', '/password-reset/request', '/portal/link-indisponivel'] as $url) {
        $conferir($url);
    }

    $this->actingAs($this->admin);
    $conferir('/inicio');
    // Nos painéis o Filament escreve outro <title>: o navegador usa o primeiro.
    expect((string) str($this->get('/inicio')->getContent())->match('#<title>(.*?)</title>#s'))->toBe('Harmonisys - Gestão, Estética e Saúde');
});

it('põe o nome e o slogan no rodapé dos PDFs', function () {
    expect(view('pdf.partials.rodape')->render())->toContain('aria-label="Harmonisys"')->toContain('Estética &amp; Saúde');
});

it('manda o e-mail de senha com a marca, sem endereço vindo do visitante', function () {
    config(['app.url' => 'https://oficial.test']);
    $html = view('emails.redefinir-senha', ['url' => 'https://oficial.test/x', 'minutos' => 60])->render();

    expect($html)->toContain('src="https://oficial.test/img/marca-email.png"')->toContain('alt="Harmonisys"')->toContain('Estética &amp; Saúde')
        ->and(is_file(base_path('public/img/marca-email.png')))->toBeTrue();
});

it('não deixa o nome antigo em nenhuma tela, e-mail, PDF ou texto do código', function () {
    $antigos = collect(['app', 'resources', 'config', 'lang'])->filter(fn ($pasta) => is_dir(base_path($pasta)))
        ->flatMap(fn ($pasta) => File::allFiles(base_path($pasta)))
        // As versões antigas ficam como foram publicadas.
        ->reject(fn ($arquivo) => $arquivo->getFilename() === 'notas-da-versao.md')
        ->filter(fn ($arquivo) => preg_match('/E&(amp;)?S\b/', $arquivo->getContents()))
        ->map->getRelativePathname()->values()->all();

    expect($antigos)->toBe([]);
});

/** Trocar o APP_NAME não pode derrubar as sessões nem abandonar o que está na fila. */
it('mantém as chaves internas de sessão, cache e fila ao trocar o nome', function (string $arquivo, string $chave) {
    $codigo = file_get_contents(config_path($arquivo));

    expect($codigo)->toContain("'{$chave}'")->not->toMatch("/slug\([^)]*APP_NAME/");
})->with([
    ['session.php', 'es-estetica-e-saude-session'],
    ['cache.php', 'es-estetica-e-saude-cache-'],
    ['database.php', 'es-estetica-e-saude-database-'],
    ['horizon.php', 'es_estetica_e_saude_horizon:'],
]);
