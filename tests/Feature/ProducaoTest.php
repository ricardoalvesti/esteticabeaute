<?php

use App\Domain\Lembretes\Models\Lembrete;
use App\Domain\Pacientes\Models\Paciente;
use App\Support\Fuso;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../Support.php';

it('envia cabeçalhos de segurança nas respostas', function () {
    $this->get('/login')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('o portal continua com Referrer-Policy no-referrer (a rota vence o padrão)', function () {
    $conta = criarConta();
    $p = comoConta($conta, fn () => Paciente::create(['nome' => 'Ana', 'aceite_lgpd_em' => now()]));
    ['token' => $token] = comoConta($conta, fn () => \App\Domain\Portal\Models\PortalAcesso::emitir($p));

    $this->get("/p/{$token}");
    $this->get('/portal')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
});

it('o comando de teste de e-mail envia a mensagem pelo servidor configurado', function () {
    Mail::fake();

    $this->artisan('es:email:testar', ['destino' => 'alguem@exemplo.com'])->assertSuccessful();
});

it('a conferência de produção acusa o ambiente de teste como não pronto', function () {
    $codigo = Artisan::call('es:producao:verificar');

    expect($codigo)->toBe(1)->and(Artisan::output())->toContain('CRÍTICO')->toContain('APP_DEBUG');
});

it('e-mail que falhou volta para a fila com Tentar de novo', function () {
    $conta = criarConta();
    $usuario = criarUsuario($conta);
    $lembrete = comoConta($conta, function () {
        $p = Paciente::create(['nome' => 'Ana', 'email' => 'ana@exemplo.com']);
        $a = \App\Domain\Atendimentos\Models\Atendimento::create(['paciente_id' => $p->id, 'data_hora' => Fuso::agora()->addDay()]);

        return Lembrete::create([
            'paciente_id' => $p->id, 'atendimento_id' => $a->id, 'tipo' => Lembrete::TIPO_SESSAO, 'canal' => Lembrete::CANAL_EMAIL,
            'status' => Lembrete::FALHOU, 'erro' => 'Connection refused', 'mensagem' => 'x', 'agendado_para' => now(),
        ]);
    });

    $this->actingAs($usuario);
    app(\App\Domain\Contas\ContaAtual::class)->definir($conta);

    \Livewire\Livewire::test(\App\Filament\Clinica\Resources\Lembretes\Pages\ListLembretes::class)
        ->filterTable('status', Lembrete::FALHOU)
        ->callTableAction('tentarDeNovo', $lembrete)
        ->assertHasNoTableActionErrors();

    $depois = comoConta($conta, fn () => $lembrete->fresh());
    expect($depois->status)->toBe(Lembrete::PENDENTE)->and($depois->erro)->toBeNull();
});

it('o Horizon só abre para a equipe da plataforma, nunca para usuário de clínica', function () {
    $conta = criarConta();
    $usuario = criarUsuario($conta);

    expect(\Illuminate\Support\Facades\Gate::forUser($usuario)->allows('viewHorizon'))->toBeFalse();
});
