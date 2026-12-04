<?php

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Contas\ContaAtual;
use App\Domain\Contas\StatusConta;
use App\Domain\Exames\Models\Exame;
use App\Domain\Exames\Models\ResultadoExame;
use App\Domain\Exames\Models\SolicitacaoExame;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Portal\Models\PortalAcesso;
use App\Support\Fuso;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Support.php';

function pacientePortal($conta, array $extra = []): Paciente
{
    return comoConta($conta, fn () => Paciente::create($extra + [
        'nome' => 'Marina Alves', 'aceite_lgpd_em' => now(), 'alergias' => 'Látex-segredo', 'telefone' => '(85) 98811-2233',
    ]));
}

function linkDe(Paciente $p, int $dias = 30): string
{
    ['token' => $token] = PortalAcesso::emitir($p, $dias);

    return $token;
}

function entrarNoPortal($teste, string $token)
{
    return $teste->get("/p/{$token}");
}

it('entra pelo link, troca o token por sessão e abre o portal', function () {
    $p = pacientePortal(criarConta('Aurora'));
    $token = linkDe($p);

    entrarNoPortal($this, $token)->assertRedirect('/portal');

    $this->get('/portal')->assertOk()->assertSee('Olá, Marina!')->assertSee('Aurora')
        ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('guarda só o hash do token', function () {
    $p = pacientePortal(criarConta());
    $token = linkDe($p);

    expect(PortalAcesso::first()->token_hash)->not->toBe($token)->and(PortalAcesso::first()->token_hash)->toBe(hash('sha256', $token));
});

it('recusa token inválido, vencido, revogado e substituído', function (string $caso) {
    $p = pacientePortal(criarConta());
    $token = match ($caso) {
        'inexistente' => str_repeat('a', 48),
        'curto' => 'abc',
        'vencido' => (function () use ($p) {
            $t = linkDe($p);
            PortalAcesso::query()->update(['expira_em' => now()->subMinute()]);

            return $t;
        })(),
        'revogado' => (function () use ($p) {
            $t = linkDe($p);
            PortalAcesso::first()->revogar();

            return $t;
        })(),
        'substituido' => (function () use ($p) {
            $antigo = linkDe($p);
            linkDe($p);

            return $antigo;
        })(),
    };

    entrarNoPortal($this, $token)->assertRedirect('/portal/link-indisponivel');
    $this->get('/portal')->assertRedirect('/portal/link-indisponivel');
})->with(['inexistente', 'curto', 'vencido', 'revogado', 'substituido']);

it('bloqueia quando a clínica está suspensa, o paciente sem LGPD ou inativo', function (string $caso) {
    $conta = criarConta('C', $caso === 'suspensa' ? StatusConta::Suspensa : StatusConta::Ativa);
    $p = pacientePortal($conta, match ($caso) {
        'sem lgpd' => ['aceite_lgpd_em' => null],
        'inativo' => ['ativo' => false],
        default => [],
    });

    entrarNoPortal($this, linkDe($p))->assertRedirect('/portal/link-indisponivel');
})->with(['suspensa', 'sem lgpd', 'inativo']);

it('uma sessão que perde a validade deixa de entrar', function () {
    $p = pacientePortal(criarConta());
    entrarNoPortal($this, linkDe($p))->assertRedirect('/portal');
    $this->get('/portal')->assertOk();

    PortalAcesso::first()->revogar();

    $this->get('/portal')->assertRedirect('/portal/link-indisponivel');
});

it('não mostra dados de saúde nem de outros pacientes', function () {
    $conta = criarConta();
    $p = pacientePortal($conta);
    comoConta($conta, function () {
        $outro = Paciente::create(['nome' => 'Outra Pessoa', 'aceite_lgpd_em' => now()]);
        Atendimento::create(['paciente_id' => $outro->id, 'data_hora' => Fuso::agora()->addDay()]);
    });

    entrarNoPortal($this, linkDe($p));

    $this->get('/portal')->assertOk()->assertDontSee('Látex-segredo')->assertDontSee('Outra Pessoa');
});

it('confirma presença e pede novo horário só do próprio atendimento futuro', function () {
    $conta = criarConta();
    $p = pacientePortal($conta);
    $outro = pacientePortal($conta, ['nome' => 'Outro Paciente']);

    [$meu, $alheio, $passado] = comoConta($conta, fn () => [
        Atendimento::create(['paciente_id' => $p->id, 'data_hora' => Fuso::agora()->addDay()]),
        Atendimento::create(['paciente_id' => $outro->id, 'data_hora' => Fuso::agora()->addDay()]),
        Atendimento::create(['paciente_id' => $p->id, 'data_hora' => Fuso::agora()->subDay()]),
    ]);

    entrarNoPortal($this, linkDe($p));

    $this->post("/portal/atendimentos/{$meu->id}/confirmar")->assertRedirect();
    $this->post("/portal/atendimentos/{$alheio->id}/confirmar")->assertNotFound();
    $this->post("/portal/atendimentos/{$passado->id}/confirmar")->assertNotFound();

    $c = comoConta($conta, fn () => $meu->fresh());
    expect($c->confirmado_em)->not->toBeNull();

    $this->post("/portal/atendimentos/{$meu->id}/remarcar", ['motivo' => 'Compromisso'])->assertRedirect();
    $c = comoConta($conta, fn () => $meu->fresh());
    expect($c->remarcacao_pedida_em)->not->toBeNull()->and($c->remarcacao_motivo)->toBe('Compromisso')->and($c->confirmado_em)->toBeNull();

    expect(comoConta($conta, fn () => $alheio->fresh()->confirmado_em))->toBeNull();
});

it('recebe exame do paciente em área privada, marcado como do paciente e ligado ao pedido', function () {
    Storage::fake('docs');
    $conta = criarConta();
    $p = pacientePortal($conta);
    $exame = comoConta($conta, function () use ($p) {
        $e = Exame::create(['nome' => 'Vitamina D']);
        SolicitacaoExame::create(['paciente_id' => $p->id, 'solicitada_em' => Fuso::hoje()])->exames()->attach($e->id);

        return $e;
    });

    entrarNoPortal($this, linkDe($p));

    $this->post('/portal/exames', ['exame_id' => $exame->id, 'arquivo' => UploadedFile::fake()->create('vitd.pdf', 200, 'application/pdf')])
        ->assertRedirect();

    $r = comoConta($conta, fn () => ResultadoExame::first());
    expect($r->origem)->toBe('paciente')->and($r->paciente_id)->toBe($p->id)->and($r->exame_id)->toBe($exame->id)
        ->and($r->solicitacao_exame_id)->not->toBeNull()->and($r->revisado_em)->toBeNull()
        ->and($r->enviado_por)->toBeNull();
    Storage::disk('docs')->assertExists($r->arquivo);
    expect($r->arquivo)->not->toContain('vitd');
});

it('ignora exame_id que a clínica não pediu a este paciente', function () {
    Storage::fake('docs');
    $conta = criarConta();
    $p = pacientePortal($conta);
    $naoPedido = comoConta($conta, fn () => Exame::create(['nome' => 'Hemograma']));

    entrarNoPortal($this, linkDe($p));
    $this->post('/portal/exames', ['exame_id' => $naoPedido->id, 'arquivo' => UploadedFile::fake()->create('x.pdf', 50, 'application/pdf')]);

    $r = comoConta($conta, fn () => ResultadoExame::first());
    expect($r->exame_id)->toBeNull()->and($r->solicitacao_exame_id)->toBeNull();
});

it('rejeita arquivo perigoso, grande demais ou data futura', function (array $campos) {
    Storage::fake('docs');
    $p = pacientePortal($conta = criarConta());
    entrarNoPortal($this, linkDe($p));

    $this->from('/portal')->post('/portal/exames', $campos)->assertSessionHasErrors();
    expect(comoConta($conta, fn () => ResultadoExame::count()))->toBe(0);
})->with([
    'executável' => fn () => [['arquivo' => UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')]],
    'php disfarçado' => fn () => [['arquivo' => UploadedFile::fake()->create('shell.php', 10, 'text/x-php')]],
    'grande' => fn () => [['arquivo' => UploadedFile::fake()->create('grande.pdf', 11000, 'application/pdf')]],
    'sem arquivo' => fn () => [[]],
    'data futura' => fn () => [['arquivo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'), 'coletado_em' => Fuso::hoje()->addDay()->toDateString()]],
]);

it('exige sessão do portal para agir e sair encerra o acesso', function () {
    $this->post('/portal/exames', [])->assertRedirect('/portal/link-indisponivel');
    $this->post('/portal/atendimentos/1/confirmar')->assertRedirect('/portal/link-indisponivel');

    $p = pacientePortal(criarConta());
    entrarNoPortal($this, linkDe($p));
    $this->post('/portal/sair')->assertRedirect('/portal/link-indisponivel');
    $this->get('/portal')->assertRedirect('/portal/link-indisponivel');
});

it('o portal não dá acesso a nada da equipe', function () {
    $p = pacientePortal(criarConta());
    entrarNoPortal($this, linkDe($p));

    $this->get('/pacientes')->assertRedirect('/login');
    $this->get('/resultados-de-exames/1/arquivo')->assertRedirect('/login');
});

it('a clínica abrir o envio do paciente marca como revisado', function () {
    Storage::fake('docs');
    Storage::disk('docs')->put('resultados/1/a.pdf', 'x');
    $conta = criarConta();
    $p = pacientePortal($conta);
    $r = comoConta($conta, fn () => ResultadoExame::create(['paciente_id' => $p->id, 'arquivo' => 'resultados/1/a.pdf', 'origem' => 'paciente']));

    $this->actingAs(criarUsuario($conta))->get("/resultados-de-exames/{$r->id}/arquivo")->assertOk();

    expect(comoConta($conta, fn () => $r->fresh()->revisado_em))->not->toBeNull();
});

it('emitir um novo link revoga os anteriores e usa a clínica do paciente', function () {
    $conta = criarConta();
    $p = pacientePortal($conta);

    linkDe($p);
    linkDe($p);

    expect(PortalAcesso::whereNull('revogado_em')->count())->toBe(1)->and(PortalAcesso::first()->conta_id)->toBe($conta->id);
});

it('a tela de pacientes carrega com as ações do portal', function () {
    $conta = criarConta();
    pacientePortal($conta);

    $this->actingAs(criarUsuario($conta))->get('/pacientes')->assertOk();
});

it('a agenda carrega com a coluna de confirmação do paciente', function () {
    $conta = criarConta();
    $p = pacientePortal($conta);
    comoConta($conta, fn () => Atendimento::create(['paciente_id' => $p->id, 'data_hora' => Fuso::agora()->addDay(), 'confirmado_em' => now()]));

    $this->actingAs(criarUsuario($conta))->get('/atendimentos')->assertOk();
});
