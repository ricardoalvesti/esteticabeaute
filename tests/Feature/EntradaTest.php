<?php

use App\Domain\Acesso\PapelUsuario;
use App\Filament\Auth\Entrar;
use App\Filament\Auth\PedirNovaSenha;
use App\Notifications\RedefinirSenha;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

require_once __DIR__.'/../Support.php';

beforeEach(fn () => Filament::setCurrentPanel('clinica'));

it('mostra a flor e a recuperação de senha na entrada da clínica', function () {
    $this->get('/login')->assertOk()
        ->assertSee('class="es-flor"', false)
        ->assertSee('class="es-petala" style="--a:-84deg;--e:2.75;--d:0.52s"', false)
        ->assertSee('Que bom ter você aqui')
        ->assertSee('Esqueci minha senha');
});

it('mantém a entrada do backoffice sóbria e sem recuperação por e-mail', function () {
    $this->get('/plataforma/login')->assertOk()
        ->assertSee('Gestão da plataforma')
        ->assertDontSee('class="es-flor"', false)
        ->assertDontSee('Esqueci minha senha');
});

it('entra com a senha certa e explica quando está errada', function () {
    $user = criarUsuario(criarConta());
    $user->update(['password' => 'senha-certa-1']);

    Livewire::test(Entrar::class)
        ->fillForm(['email' => $user->email, 'password' => 'errada'])->call('authenticate')
        ->assertHasFormErrors(['email'])->assertSee('E-mail ou senha não conferem');
    $this->assertGuest();

    Livewire::test(Entrar::class)
        ->fillForm(['email' => $user->email, 'password' => 'senha-certa-1'])->call('authenticate')
        ->assertHasNoFormErrors();
    $this->assertAuthenticatedAs($user);
});

it('envia o link com o endereço oficial do sistema, mesmo com outro Host no pedido', function () {
    Notification::fake();
    config(['app.url' => 'https://oficial.test']);
    $user = criarUsuario(criarConta());

    Livewire::withHeaders(['Host' => 'malicioso.test'])->test(PedirNovaSenha::class)
        ->fillForm(['email' => $user->email])->call('request')
        ->assertNotified('Confira seu e-mail');

    Notification::assertSentTo($user, RedefinirSenha::class, function (RedefinirSenha $aviso) use ($user) {
        $email = $aviso->toMail($user);

        return parse_url($aviso->url, PHP_URL_HOST) === 'oficial.test'
            && $email->subject === 'Crie uma nova senha no Harmonisys'
            && str_contains((string) $email->render(), 'Criar nova senha');
    });
    expect(url('/'))->not->toContain('oficial.test');
});

it('responde igual e não envia nada para e-mail sem cadastro ou usuário desativado', function () {
    Notification::fake();
    $conta = criarConta();
    $inativo = criarUsuario($conta, PapelUsuario::Recepcao);
    $inativo->update(['ativo' => false]);

    foreach (['ninguem@exemplo.test', $inativo->email] as $email) {
        Livewire::test(PedirNovaSenha::class)->fillForm(['email' => $email])->call('request')->assertNotified('Confira seu e-mail');
    }

    Notification::assertNothingSent();
});

it('cria a nova senha pelo link, uma única vez', function () {
    $user = criarUsuario(criarConta());
    $token = Password::broker()->createToken($user);
    $trocar = fn (string $senha) => Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
        ->fillForm(['password' => $senha, 'passwordConfirmation' => $senha])->call('resetPassword');

    $trocar('nova-senha-1')->assertNotified('Senha criada. Entre com a nova senha.');
    expect(Hash::check('nova-senha-1', $user->fresh()->password))->toBeTrue();

    $trocar('outra-senha-2')->assertNotified('Este link não vale mais. Peça um novo em "Esqueci minha senha".');
    expect(Hash::check('nova-senha-1', $user->fresh()->password))->toBeTrue();
});

it('não leva para a plataforma quem entra na clínica depois de ter passado por ela', function (string $visitado) {
    $user = criarUsuario(criarConta());
    $user->update(['password' => 'senha-certa-1']);
    $this->get($visitado)->assertRedirect('/plataforma/login');
    Filament::setCurrentPanel('clinica');

    Livewire::test(Entrar::class)
        ->fillForm(['email' => $user->email, 'password' => 'senha-certa-1'])->call('authenticate')
        ->assertRedirect(Filament::getUrl());
})->with(['/plataforma', '/plataforma/profile']);

it('continua levando à tela da clínica que a pessoa tinha pedido', function () {
    $user = criarUsuario(criarConta());
    $user->update(['password' => 'senha-certa-1']);
    $this->get('/pacientes')->assertRedirect('/login');

    Livewire::test(Entrar::class)
        ->fillForm(['email' => $user->email, 'password' => 'senha-certa-1'])->call('authenticate')
        ->assertRedirect(url('/pacientes'));
});

it('leva ao sistema quem já está logado e toca em Entrar, mesmo depois de passar pela plataforma', function () {
    $this->actingAs(criarUsuario(criarConta()));
    $this->get('/plataforma')->assertRedirect('/plataforma/login');
    Filament::setCurrentPanel('clinica');

    $this->get('/login')->assertRedirect(url('/entrar'));
});
