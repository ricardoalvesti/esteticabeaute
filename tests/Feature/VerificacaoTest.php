<?php

use App\Domain\Acesso\PapelUsuario;
use App\Filament\Auth\Entrar;
use App\Filament\Auth\PedirNovaSenha;
use App\Notifications\RedefinirSenha;
use Filament\Facades\Filament;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

require_once __DIR__.'/../Support.php';

beforeEach(function () {
    Filament::setCurrentPanel('clinica');
    config(['services.turnstile.site_key' => 'chave-publica', 'services.turnstile.secret_key' => 'chave-secreta']);
    Http::preventStrayRequests();
});

function cloudflareResponde(bool $aceita = true, int $status = 200): void
{
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => $aceita], $status)]);
}

function usuarioComSenha(): App\Models\User
{
    $user = criarUsuario(criarConta(), PapelUsuario::Recepcao);
    $user->update(['password' => 'senha-certa-1']);

    return $user;
}

function tentarEntrar(string $email, ?string $resposta, string $senha = 'senha-certa-1')
{
    return Livewire::test(Entrar::class)
        ->fillForm(['email' => $email, 'password' => $senha])
        ->set('verificacao', $resposta)
        ->call('authenticate');
}

it('mostra a verificação nas três telas de acesso', function (string $endereco) {
    $this->get($endereco)->assertOk()->assertSee('es-verificacao', false)->assertSee('chave-publica', false)
        ->assertDontSee('chave-secreta', false);
})->with(['/login', '/plataforma/login', '/password-reset/request']);

it('fica desligada quando falta uma das chaves', function (string $chave) {
    config(["services.turnstile.{$chave}" => null]);
    $user = usuarioComSenha();

    $this->get('/login')->assertOk()->assertDontSee('es-verificacao', false);
    tentarEntrar($user->email, null)->assertHasNoErrors();

    $this->assertAuthenticatedAs($user);
    Http::assertNothingSent();
})->with(['site_key', 'secret_key']);

it('não entra sem a resposta da verificação, mesmo com a senha certa', function () {
    tentarEntrar(usuarioComSenha()->email, null)
        ->assertHasErrors('verificacao')->assertSee('Aguarde a verificação terminar');

    $this->assertGuest();
    Http::assertNothingSent();
});

it('não entra quando a Cloudflare recusa a resposta', function () {
    cloudflareResponde(false);

    tentarEntrar(usuarioComSenha()->email, 'resposta-ruim')
        ->assertHasErrors('verificacao')->assertSee('Não conseguimos confirmar que você é uma pessoa');

    $this->assertGuest();
});

it('entra com a resposta aceita, conferida no servidor com a chave secreta', function () {
    cloudflareResponde();
    $user = usuarioComSenha();

    tentarEntrar($user->email, 'resposta-boa')->assertHasNoErrors();

    $this->assertAuthenticatedAs($user);
    Http::assertSent(fn ($pedido) => $pedido['secret'] === 'chave-secreta' && $pedido['response'] === 'resposta-boa' && filled($pedido['remoteip']));
});

it('deixa entrar quando o serviço da Cloudflare está fora do ar', function (string $falha) {
    Http::fake(['challenges.cloudflare.com/*' => $falha === 'rede'
        ? fn () => throw new ConnectionException('sem rede')
        : Http::response('erro', 503)]);
    $user = usuarioComSenha();

    tentarEntrar($user->email, 'resposta')->assertHasNoErrors();

    $this->assertAuthenticatedAs($user);
})->with(['rede', 'erro 503']);

it('descarta a resposta usada e pede uma nova depois de errar a senha', function () {
    cloudflareResponde();

    tentarEntrar(usuarioComSenha()->email, 'resposta-boa', 'errada')
        ->assertHasFormErrors(['email'])
        ->assertSet('verificacao', null)
        ->assertDispatched('es-verificacao-renovar');
});

it('não gasta a resposta quando falta preencher o formulário', function () {
    tentarEntrar('', 'resposta-boa', '')
        ->assertHasFormErrors(['email', 'password'])
        ->assertSet('verificacao', 'resposta-boa');

    Http::assertNothingSent();
});

it('protege também a entrada da plataforma', function () {
    Filament::setCurrentPanel('plataforma');
    cloudflareResponde(false);

    tentarEntrar('admin@exemplo.test', 'resposta-ruim')->assertHasErrors('verificacao');
});

it('só envia o link de nova senha depois da verificação', function () {
    Notification::fake();
    cloudflareResponde();
    $user = usuarioComSenha();
    $pedir = fn (?string $resposta) => Livewire::test(PedirNovaSenha::class)
        ->fillForm(['email' => $user->email])->set('verificacao', $resposta)->call('request');

    $pedir(null)->assertHasErrors('verificacao');
    Notification::assertNothingSent();

    $pedir('resposta-boa')->assertNotified('Confira seu e-mail');
    Notification::assertSentTo($user, RedefinirSenha::class);
});
