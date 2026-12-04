<?php

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Atendimentos\StatusAtendimento;
use App\Domain\Lembretes\EnviadorDeEmails;
use App\Domain\Lembretes\GeradorDeLembretes;
use App\Domain\Lembretes\Models\Lembrete;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Procedimentos\Models\Procedimento;
use App\Mail\LembreteMail;
use App\Support\Fuso;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/../Support.php';

function contaComLembretes(array $extra = [])
{
    $conta = criarConta('Clínica Lembrete');
    $conta->update(['lembretes_ativos' => true] + $extra);

    return $conta->fresh();
}

function pacienteContatavel(array $extra = []): Paciente
{
    return Paciente::create($extra + [
        'nome' => 'Marina Alves', 'email' => 'marina@exemplo.test', 'telefone' => '(85) 98811-2233', 'aceite_lgpd_em' => now(),
    ]);
}

function sessaoEm($horas, Paciente $p, array $extra = []): Atendimento
{
    return Atendimento::create($extra + [
        'paciente_id' => $p->id, 'data_hora' => Fuso::agora()->addHours($horas), 'procedimento_id' => Procedimento::create(['nome' => 'Limpeza '.uniqid()])->id,
    ]);
}

it('gera lembretes de e-mail e WhatsApp para sessão dentro da janela', function () {
    $conta = contaComLembretes();

    $novos = comoConta($conta, function () use ($conta) {
        sessaoEm(10, pacienteContatavel());

        return (new GeradorDeLembretes)->gerar($conta);
    });

    expect($novos)->toBe(2);

    $l = comoConta($conta, fn () => Lembrete::all());
    expect($l->pluck('canal')->sort()->values()->all())->toBe(['email', 'whatsapp'])
        ->and($l->first()->mensagem)->toContain('Marina')->toContain('Clínica Lembrete');
});

it('não gera nada com os lembretes desligados', function () {
    $conta = criarConta();

    $novos = comoConta($conta, function () use ($conta) {
        sessaoEm(10, pacienteContatavel());

        return (new GeradorDeLembretes)->gerar($conta);
    });

    expect($novos)->toBe(0);
});

it('não gera para sessão fora da janela, passada ou já cancelada', function () {
    $conta = contaComLembretes(['lembrete_sessao_horas' => 24]);

    $novos = comoConta($conta, function () use ($conta) {
        $p = pacienteContatavel();
        sessaoEm(48, $p);
        sessaoEm(-2, $p);
        sessaoEm(5, $p, ['status' => StatusAtendimento::Cancelado]);

        return (new GeradorDeLembretes)->gerar($conta);
    });

    expect($novos)->toBe(0);
});

it('respeita LGPD e a recusa de lembretes', function (array $dadosPaciente) {
    $conta = contaComLembretes();

    $novos = comoConta($conta, function () use ($conta, $dadosPaciente) {
        sessaoEm(10, pacienteContatavel($dadosPaciente));

        return (new GeradorDeLembretes)->gerar($conta);
    });

    expect($novos)->toBe(0);
})->with([
    'sem aceite LGPD' => [['aceite_lgpd_em' => null]],
    'recusou lembretes' => [['aceita_lembretes' => false]],
    'inativo' => [['ativo' => false]],
]);

it('só cria os canais possíveis para o paciente e para a clínica', function () {
    $conta = contaComLembretes(['lembrete_whatsapp' => false]);

    $canais = comoConta($conta, function () use ($conta) {
        sessaoEm(10, pacienteContatavel(['telefone' => null]));
        sessaoEm(11, pacienteContatavel(['nome' => 'Outra', 'email' => null]));
        (new GeradorDeLembretes)->gerar($conta);

        return Lembrete::pluck('canal')->all();
    });

    expect($canais)->toBe(['email']);
});

it('é idempotente: rodar de novo não duplica', function () {
    $conta = contaComLembretes();

    [$a, $b] = comoConta($conta, function () use ($conta) {
        sessaoEm(10, pacienteContatavel());
        $g = new GeradorDeLembretes;

        return [$g->gerar($conta), $g->gerar($conta)];
    });

    expect($a)->toBe(2)->and($b)->toBe(0);
});

it('lembra do retorno previsto, mas não de quem já voltou ou já tem horário', function () {
    $conta = contaComLembretes(['lembrete_retorno_dias' => 15]);

    $tipos = comoConta($conta, function () use ($conta) {
        $proc = Procedimento::create(['nome' => 'Toxina', 'intervalo_manutencao_meses' => 4]);

        $realizado = fn (Paciente $p) => Atendimento::create([
            'paciente_id' => $p->id, 'procedimento_id' => $proc->id,
            'data_hora' => Fuso::agora()->subMonths(4)->addDays(5), 'status' => StatusAtendimento::Realizado,
        ]);

        $precisa = pacienteContatavel(['nome' => 'Precisa Voltar']);
        $realizado($precisa);

        $jaMarcou = pacienteContatavel(['nome' => 'Ja Marcou', 'email' => 'jm@exemplo.test']);
        $realizado($jaMarcou);
        Atendimento::create(['paciente_id' => $jaMarcou->id, 'data_hora' => Fuso::agora()->addDays(3)]);

        (new GeradorDeLembretes)->gerar($conta);

        return Lembrete::where('tipo', 'retorno')->with('paciente')->get()->pluck('paciente.nome')->unique()->values()->all();
    });

    expect($tipos)->toBe(['Precisa Voltar']);
});

it('envia os e-mails pendentes e deixa o WhatsApp na fila', function () {
    Mail::fake();
    $conta = contaComLembretes();

    comoConta($conta, function () use ($conta) {
        sessaoEm(10, pacienteContatavel());
        (new GeradorDeLembretes)->gerar($conta);

        expect((new EnviadorDeEmails)->enviar($conta))->toBe(1);

        expect(Lembrete::where('canal', 'email')->first()->status)->toBe('enviado')
            ->and(Lembrete::where('canal', 'whatsapp')->first()->status)->toBe('pendente');
    });

    Mail::assertSent(LembreteMail::class, fn ($m) => $m->hasTo('marina@exemplo.test'));
});

it('marca como falhou quando o e-mail não sai', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP fora do ar'));
    $conta = contaComLembretes();

    comoConta($conta, function () use ($conta) {
        sessaoEm(10, pacienteContatavel());
        (new GeradorDeLembretes)->gerar($conta);
        (new EnviadorDeEmails)->enviar($conta);

        $l = Lembrete::where('canal', 'email')->first();
        expect($l->status)->toBe('falhou')->and($l->erro)->toContain('SMTP');
    });
});

it('o comando processa só clínicas ativas com lembretes ligados', function () {
    Mail::fake();
    $ligada = contaComLembretes();
    $desligada = criarConta('Desligada');
    comoConta($ligada, fn () => sessaoEm(10, pacienteContatavel()));
    comoConta($desligada, fn () => sessaoEm(10, pacienteContatavel()));

    $this->artisan('lembretes:processar')->assertSuccessful();

    expect(comoConta($ligada, fn () => Lembrete::count()))->toBe(2)
        ->and(comoConta($desligada, fn () => Lembrete::count()))->toBe(0);
});

it('isola a fila entre clínicas', function () {
    $a = contaComLembretes();
    $b = criarConta('Outra');
    comoConta($a, function () use ($a) {
        sessaoEm(10, pacienteContatavel());
        (new GeradorDeLembretes)->gerar($a);
    });

    expect(comoConta($b, fn () => Lembrete::count()))->toBe(0);
});

it('monta o link do WhatsApp com a mensagem pronta', function () {
    $conta = contaComLembretes();

    $link = comoConta($conta, function () use ($conta) {
        sessaoEm(10, pacienteContatavel());
        (new GeradorDeLembretes)->gerar($conta);

        return Lembrete::where('canal', 'whatsapp')->first()->linkWhatsapp();
    });

    expect($link)->toStartWith('https://wa.me/5585988112233?text=')->toContain(rawurlencode('Marina'));
});

it('carrega as telas de lembretes', function (string $url) {
    $this->actingAs(criarUsuario(criarConta()))->get($url)->assertOk();
})->with(['/lembretes', '/configurar-lembretes']);

it('só o administrador configura lembretes', function () {
    $this->actingAs(criarUsuario(criarConta(), \App\Domain\Acesso\PapelUsuario::Recepcao))->get('/configurar-lembretes')->assertForbidden();
});

it('salva a configuração de lembretes pela tela', function () {
    $conta = criarConta();
    $this->actingAs(criarUsuario($conta));
    app(\App\Domain\Contas\ContaAtual::class)->definir($conta);

    \Livewire\Livewire::test(\App\Filament\Clinica\Pages\ConfiguracaoLembretes::class)
        ->fillForm(['lembretes_ativos' => true, 'lembrete_sessao_horas' => 12, 'lembrete_retorno_dias' => 7, 'lembrete_email' => true, 'lembrete_whatsapp' => false])
        ->call('salvar')
        ->assertHasNoFormErrors();

    $conta->refresh();
    expect($conta->lembretes_ativos)->toBeTrue()->and($conta->lembrete_sessao_horas)->toBe(12)
        ->and($conta->lembrete_retorno_dias)->toBe(7)->and($conta->lembrete_whatsapp)->toBeFalse();
});

it('o toque do WhatsApp marca como enviado e redireciona só para a clínica dona', function () {
    $conta = contaComLembretes();
    $id = comoConta($conta, function () use ($conta) {
        sessaoEm(10, pacienteContatavel());
        (new GeradorDeLembretes)->gerar($conta);

        return Lembrete::where('canal', 'whatsapp')->first()->id;
    });

    $this->actingAs(criarUsuario(criarConta('Outra')))->get("/lembretes/{$id}/whatsapp")->assertNotFound();

    $this->actingAs(criarUsuario($conta))->get("/lembretes/{$id}/whatsapp")
        ->assertRedirectContains('https://wa.me/5585988112233?text=');

    expect(comoConta($conta, fn () => Lembrete::find($id)->status))->toBe('enviado');
});
