<?php

use App\Domain\Atendimentos\Models\Atendimento;
use App\Domain\Exames\Models\ResultadoExame;
use App\Domain\Fichas\FichaFluxo;
use App\Domain\Fichas\TermoRenderizado;
use App\Domain\Lembretes\GeradorDeLembretes;
use App\Domain\Pacientes\Models\Paciente;
use App\Domain\Portal\Models\PortalAcesso;
use App\Filament\Clinica\Pages\Agenda;
use App\Filament\Clinica\Resources\Aplicacao\Pages\CreateMapaAplicacao;
use App\Filament\Clinica\Resources\Atendimentos\Pages\CreateAtendimento;
use App\Filament\Clinica\Resources\Atendimentos\Pages\ListAtendimentos;
use App\Filament\Clinica\Resources\Exames\Pages\ListResultadosExame;
use App\Filament\Clinica\Resources\Exames\Pages\CreateSolicitacaoExame;
use App\Filament\Clinica\Resources\Suplementacao\Pages\CreateIndicacaoSuplementacao;
use App\Support\Fuso;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../FichaSupport.php';

/** 03/12/2026 às 22:30 em Fortaleza; no relógio UTC já é 04/12. */
beforeEach(function () {
    config(['app.fuso' => 'America/Fortaleza']);
    Carbon::setTestNow(Carbon::parse('2026-12-04 01:30:00', 'UTC'));
    Storage::fake('docs');
    $this->conta = criarConta();
    $this->user = criarUsuario($this->conta);
});

afterEach(fn () => Carbon::setTestNow());

function pacienteDoFuso($conta, array $extra = []): Paciente
{
    return comoConta($conta, fn () => Paciente::create($extra + [
        'nome' => 'Marina Alves', 'telefone' => '(85) 98811-2233', 'aceite_lgpd_em' => now(),
    ]));
}

it('sabe o dia e a hora do relógio local', function () {
    expect(Fuso::hoje()->toDateTimeString())->toBe('2026-12-03 00:00:00')
        ->and(Fuso::agora()->toDateTimeString())->toBe('2026-12-03 22:30:00')
        ->and(Fuso::local(now())->format('d/m/Y H:i'))->toBe('03/12/2026 22:30')
        ->and(Fuso::local(null))->toBeNull()
        // O armazenamento continua em UTC.
        ->and(now()->toDateTimeString())->toBe('2026-12-04 01:30:00')
        ->and(config('app.timezone'))->toBe('UTC');
});

it('o fuso vem da configuração', function () {
    config(['app.fuso' => 'America/Rio_Branco']);

    expect(Fuso::agora()->toDateTimeString())->toBe('2026-12-03 20:30:00');
});

it('formulários novos abrem com a data de hoje no horário local', function (string $pagina, string $campo) {
    $this->actingAs($this->user);

    comoConta($this->conta, function () use ($pagina, $campo) {
        $valor = Livewire::test($pagina)->get("data.{$campo}");

        expect(substr((string) $valor, 0, 10))->toBe('2026-12-03');
    });
})->with([
    'mapa de aplicação' => [CreateMapaAplicacao::class, 'aplicada_em'],
    'solicitação de exames' => [CreateSolicitacaoExame::class, 'solicitada_em'],
    'suplementação' => [CreateIndicacaoSuplementacao::class, 'indicada_em'],
]);

it('o novo atendimento sugere a próxima hora cheia local', function () {
    $this->actingAs($this->user);

    comoConta($this->conta, fn () => expect((string) Livewire::test(CreateAtendimento::class)->get('data.data_hora'))
        ->toStartWith('2026-12-03 23:00'));
});

it('a agenda abre no dia local', function () {
    $this->actingAs($this->user);

    comoConta($this->conta, fn () => Livewire::test(Agenda::class)->assertSet('data', '2026-12-03')
        ->call('irPara', '2026-12-10')->call('hoje')->assertSet('data', '2026-12-03'));
});

it('a lista de hoje mostra o atendimento da noite e não o de amanhã', function () {
    $p = pacienteDoFuso($this->conta);
    $this->actingAs($this->user);

    comoConta($this->conta, function () use ($p) {
        $hoje = Atendimento::create(['paciente_id' => $p->id, 'data_hora' => '2026-12-03 23:00:00']);
        $amanha = Atendimento::create(['paciente_id' => $p->id, 'data_hora' => '2026-12-04 09:00:00']);

        Livewire::test(ListAtendimentos::class)->set('activeTab', 'hoje')
            ->assertCanSeeTableRecords([$hoje])->assertCanNotSeeTableRecords([$amanha]);
    });
});

it('lembra a sessão que ainda vai acontecer hoje à noite, e não a que já passou', function () {
    $this->conta->update(['lembretes_ativos' => true]);
    $p = pacienteDoFuso($this->conta);

    $novos = comoConta($this->conta, function () use ($p) {
        Atendimento::create(['paciente_id' => $p->id, 'data_hora' => '2026-12-03 21:00:00']);
        Atendimento::create(['paciente_id' => $p->id, 'data_hora' => '2026-12-03 23:00:00']);

        return (new GeradorDeLembretes)->gerar($this->conta->fresh());
    });

    // Só a das 23h (WhatsApp; a paciente não tem e-mail).
    expect($novos)->toBe(1);
});

it('o portal mostra o horário desta noite e recusa coleta datada de amanhã', function () {
    $p = pacienteDoFuso($this->conta);
    comoConta($this->conta, fn () => Atendimento::create(['paciente_id' => $p->id, 'data_hora' => '2026-12-03 23:00:00']));
    ['token' => $token] = comoConta($this->conta, fn () => PortalAcesso::emitir($p, 30));

    $this->get("/p/{$token}")->assertRedirect('/portal');
    $this->get('/portal')->assertOk()->assertSee('às 23:00')->assertSee('max="2026-12-03"', false);

    $this->post('/portal/exames', ['coletado_em' => '2026-12-04'])->assertSessionHasErrors('coletado_em');
    $this->post('/portal/exames', ['coletado_em' => '2026-12-03'])->assertSessionDoesntHaveErrors('coletado_em');
});

it('a idade só muda quando o aniversário chega no horário local', function () {
    $p = pacienteDoFuso($this->conta, ['data_nascimento' => '2000-12-04']);

    expect($p->idade())->toBe(25);

    Carbon::setTestNow(Carbon::parse('2026-12-04 03:00:00', 'UTC'));

    expect($p->idade())->toBe(26);
});

it('a ficha assinada à noite sai com a data e a hora locais, sem mudar o que foi gravado', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));
    $f = comoConta($this->conta, fn () => $f->fresh());

    // Gravado em UTC, como sempre.
    expect(DB::table('fichas')->where('id', $f->id)->value('assinada_em'))->toBe('2026-12-04 01:30:00')
        ->and($f->assinada_em->toIso8601String())->toBe('2026-12-04T01:30:00+00:00');

    $antes = comoConta($this->conta, fn () => DB::table('fichas')->where('id', $f->id)->first());
    $html = comoConta($this->conta, fn () => view('pdf.ficha', ['ficha' => $f])->render());

    expect($html)->toContain('03/12/2026 22:30')->not->toContain('04/12/2026')->toContain($f->hash);

    // A data do termo de revogação, preenchida na leitura, também é a local.
    $f->copia_modelo = ['texto_aceito' => ['revogacao' => 'Assinado em {data_assinatura}.']] + $f->copia_modelo;
    expect(TermoRenderizado::de($f)['revogacao'])->toBe('Assinado em 03/12/2026.');

    expect(comoConta($this->conta, fn () => DB::table('fichas')->where('id', $f->id)->first()))->toEqual($antes);
});

it('a aplicação registrada sem data fica no dia local', function () {
    $f = assinar($this->conta, fichaPronta($this->conta));
    $mapa = comoConta($this->conta, fn () => FichaFluxo::registrarAplicacao($f, ['pontos' => []], $this->user));

    expect($mapa->aplicada_em->toDateString())->toBe('2026-12-03');
});

it('as listas mostram os registros automáticos no horário local', function () {
    $p = pacienteDoFuso($this->conta);
    $this->actingAs($this->user);

    comoConta($this->conta, function () use ($p) {
        $r = ResultadoExame::create(['paciente_id' => $p->id, 'arquivo' => 'x.pdf', 'nome_original' => 'x.pdf']);

        Livewire::test(ListResultadosExame::class)
            ->toggleAllTableColumns()
            ->assertTableColumnFormattedStateSet('created_at', '03/12/2026 22:30', $r);

        // Coluna só com a data de um registro automático.
        $f = \App\Domain\Fichas\FichaFluxo::criar($p, \App\Domain\Fichas\Models\FichaModelo::where('chave', 'toxina')->firstOrFail(), null, $this->user);

        Livewire::test(\App\Filament\Clinica\Resources\Fichas\Pages\ListFichas::class)
            ->assertTableColumnFormattedStateSet('created_at', '03/12/2026', $f);
    });
});

it('os outros PDFs informam a hora local em que foram gerados', function () {
    $p = pacienteDoFuso($this->conta);

    comoConta($this->conta, function () use ($p) {
        $s = \App\Domain\Exames\Models\SolicitacaoExame::create(['paciente_id' => $p->id, 'solicitada_em' => Fuso::hoje()]);

        expect(view('pdf.solicitacao-exames', ['solicitacao' => $s, 'clinica' => $this->conta])->render())
            ->toContain('03/12/2026 22:30')->not->toContain('04/12/2026');
    });
});

/** `today()` e `now()->toDateString()` dão o dia em UTC. Dia do calendário sempre pelo `Fuso`. */
it('nenhum código usa o dia em UTC', function () {
    $achados = [];

    foreach ([app_path(), resource_path('views'), database_path('seeders')] as $pasta) {
        foreach (Illuminate\Support\Facades\File::allFiles($pasta) as $arquivo) {
            if (str_ends_with($arquivo->getFilename(), '.php')
                && preg_match('/(?<![\w>:])today\(\)|Carbon::today\(|(?<![\w>:])now\(\)->(toDateString|translatedFormat|format)\(/', $arquivo->getContents())) {
                $achados[] = $arquivo->getRelativePathname();
            }
        }
    }

    expect($achados)->toBe([]);
});
